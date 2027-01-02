<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\Block;
use App\Models\Book;
use App\Models\Message;
use App\Models\Offer;
use App\Models\OfferStatus;
use App\Models\User;
use App\Notifications\CounterofferReceived;
use App\Notifications\DeliveryPending;
use App\Notifications\ExchangeCompleted;
use App\Notifications\OfferAccepted;
use App\Notifications\OfferCancelled;
use App\Notifications\OfferReceived;
use App\Notifications\OfferRejected;
use App\Notifications\OtherOffersCancelled;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Creating offers: trades (#55) and donation requests (#59); cancelling them (#65); accepting, rejecting,
 * counteroffering and expiring them (#57, #61).
 * StoreOfferRequest checks the shape of the request (422); the business rules live here (409).
 * Laravel injects it into the controllers by type-hint (no constructor needed).
 *
 * Every answer locks the offer's books first (in id order, as create() does) and then the offer, so two
 * answers that touch the same book wait for each other instead of deadlocking. Cards and notifications are
 * written in the same transaction: if anything fails, nothing is saved.
 */
class OfferService
{
    private const REQUESTABLE_STATUSES = ['available', 'locked'];

    private const OPEN_STATUSES = Offer::OPEN_STATUSES;

    /** @var array<string, int> offer_statuses ids by code, looked up once */
    private array $statusIds = [];

    public function create(User $requester, array $data): Offer
    {
        $offer = DB::transaction(function () use ($requester, $data) {
            // The requested book and, in a trade, the offered one: locked in one query, in id order
            $ids = array_filter([$data['requested_book_id'], $data['offered_book_id'] ?? null]);
            $books = Book::with('user')->whereKey($ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');

            $requested = $books[$data['requested_book_id']];
            $offered = $data['type'] === 'trade' ? $books[$data['offered_book_id']] : null;

            // The checks - order matters!!
            $this->ensureNotOwnBook($requester, $requested);
            $this->ensureNotBlocked($requester, $requested->user);
            $this->ensureRequestable($requested);
            if ($data['type'] === 'donation') {
                $this->ensureDonationAllowed($requested);
            } else {
                $this->ensureTradeAllowed($requested);
            }
            $this->ensureNoOpenOffer($requester, $requested);
            if ($offered !== null) {
                $this->ensureOfferable($offered);
                $this->ensureUnderOfferLimit($offered, 'Ya has ofrecido «'.$offered->title.'» en '.Offer::MAX_PER_OFFERED_BOOK.' ofertas. Cancela una para hacer otra.');
            }

            $offer = $requester->offers()->make([
                'type' => $data['type'],
                'book_requested_id' => $data['requested_book_id'],
                'book_offered_id' => $data['offered_book_id'] ?? null,
                'message' => $data['message'] ?? null,
            ]);
            // $offer->forceFill(['offer_status_id' => OfferStatus::where('code', 'pending')->value('id')])->save();
            $offer->forceFill([
                'offer_status_id' => $this->statusId('pending'),
                'expires_at' => now()->addDays(Offer::EXPIRY_DAYS),
            ])->save();

            if ($offered !== null) {
                $offered->forceFill(['status' => 'locked'])->save();
            }

            $card = $offer->messages()->create(['type' => 'offer_created']);

            $offer->forceFill(['requester_last_read_at' => $card->created_at])->save();

            return $offer;
        });

        $offer->requestedBook->user->notify(new OfferReceived($offer));

        return $offer;
    }

    /**
     * The requester withdraws a pending request (RF-24), or either party cancels an accepted exchange before it is
     * completed (#63). Its books are available again, unless the offered one is still in another offer.
     * OfferPolicy::cancel already checked who.
     *
     * @throws BusinessRuleException INVALID_STATUS
     */
    public function cancel(Offer $offer, User $actor): Offer
    {
        $before = $offer->status->code;

        DB::transaction(function () use ($offer, $actor, $before) {
            $locked = $this->lockOffer($offer);
            $status = $locked->status->code;

            // if ($locked->status->code !== 'pending') {
            if (! in_array($status, ['pending', 'accepted'], true)) {
                throw new BusinessRuleException('INVALID_STATUS', 'Solo se puede cancelar una solicitud pendiente o un intercambio aceptado.');
            }
            // Accepted just now, while they were withdrawing the request: they haven't chosen to cancel an exchange
            if ($status !== $before) {
                throw new BusinessRuleException('INVALID_STATUS', 'La solicitud ha cambiado: vuelve a cargarla.');
            }

            $this->setStatus($locked, 'cancelled');
            $this->releaseOfferedBook($locked);
            if ($status === 'accepted') {
                $this->moveReservedBooks($locked, 'available');
            }

            $this->markReadBy($locked, $actor, $locked->messages()->create(['type' => 'cancelled']));

            $this->otherParty($locked, $actor)->notify(new OfferCancelled($locked, $status === 'accepted' ? 'exchange' : 'withdrawn'));
        });

        return $offer->refresh();
    }

    /**
     * RF-25: $actor confirms the delivery. With the first confirmation the exchange stays accepted and the other party
     * is asked to confirm; with the second it is completed (RN-11). Confirming again changes nothing, so a double
     * click is not an error, not even when the first click completed it.
     *
     * @throws BusinessRuleException INVALID_STATUS
     */
    public function confirmDelivery(Offer $offer, User $actor): Offer
    {
        DB::transaction(function () use ($offer, $actor) {
            $locked = $this->lockOffer($offer);
            $status = $locked->status->code;
            [$mine, $theirs] = $locked->isRequester($actor)
                ? ['requester_confirmed_at', 'owner_confirmed_at']
                : ['owner_confirmed_at', 'requester_confirmed_at'];

            if ($locked->getAttribute($mine) !== null && in_array($status, ['accepted', 'completed'], true)) {
                return;
            }
            if ($status !== 'accepted') {
                throw new BusinessRuleException('INVALID_STATUS', 'Solo se puede confirmar la entrega de un intercambio aceptado.');
            }

            $locked->forceFill([$mine => now()])->save();
            $card = $locked->messages()->create(['type' => 'delivery_confirmed']);

            if ($locked->getAttribute($theirs) === null) {
                $this->otherParty($locked, $actor)->notify(new DeliveryPending($locked, $actor));
            } else {
                $card = $this->complete($locked);
            }

            $this->markReadBy($locked, $actor, $card);
        });

        return $offer->refresh();
    }

    /**
     * RN-11: only one party confirmed the delivery, and 3 days have passed since. Called by offers:complete.
     * False if it is no longer the case once locked (the other one has just confirmed, or it was cancelled).
     */
    public function completeOverdue(Offer $offer): bool
    {
        return DB::transaction(function () use ($offer) {
            $locked = $this->lockOffer($offer);
            $confirmedAt = $locked->requester_confirmed_at ?? $locked->owner_confirmed_at;

            if ($locked->status->code !== 'accepted' || $confirmedAt === null || now()->subDays(Offer::DELIVERY_DAYS)->lessThan($confirmedAt)) {
                return false;
            }

            $this->complete($locked, automatic: true);

            return true;
        });
    }

    /**
     * RF-21, RF-23: the owner accepts a pending request, or the requester accepts the counteroffer.
     * Both books become reserved (RN-08). Every other open offer that asks for one of them is rejected (RN-06),
     * and the ones where one of them was offered are cancelled (RN-07); the books those offers locked are free again.
     *
     * @throws BusinessRuleException INVALID_STATUS when it isn't $actor's turn any more,
     *                               BOOK_NOT_AVAILABLE when a book or a user changed since the request was made
     */
    public function accept(Offer $offer, User $actor): Offer
    {
        DB::transaction(function () use ($offer, $actor) {
            $locked = $this->lockOffer($offer, $this->bookIds($this->othersWith($offer, [$offer->book_requested_id, $offer->book_offered_id])->get()));
            $this->ensureTurn($locked, $actor);
            $this->ensureStillPossible($locked);

            $this->setStatus($locked, 'accepted');

            $bookIds = array_values(array_filter([$locked->book_requested_id, $locked->book_offered_id]));
            Book::whereKey($bookIds)->update(['status' => 'reserved']);

            $this->closeOffersForReservedBooks($locked, $bookIds);

            $card = $locked->messages()->create(['type' => 'accepted']);
            $this->markReadBy($locked, $actor, $card);

            $this->otherParty($locked, $actor)->notify(new OfferAccepted($locked));
        });

        return $offer->refresh();
    }

    /**
     * The owner rejects a pending request, or the requester rejects the counteroffer.
     * The book offered in it is free again if no other offer uses it; the requested one doesn't change.
     *
     * @throws BusinessRuleException INVALID_STATUS when it isn't $actor's turn any more
     */
    public function reject(Offer $offer, User $actor): Offer
    {
        DB::transaction(function () use ($offer, $actor) {
            $locked = $this->lockOffer($offer);
            $this->ensureTurn($locked, $actor);

            $this->setStatus($locked, 'rejected');
            $this->releaseOfferedBook($locked);

            $card = $locked->messages()->create(['type' => 'rejected']);
            $this->markReadBy($locked, $actor, $card);

            $this->otherParty($locked, $actor)->notify(new OfferRejected($locked));
        });

        return $offer->refresh();
    }

    /**
     * RN-09: the owner asks for another book of the requester instead of the one offered, once per trade.
     * The old book is free again, the new one is locked, and the 3 days start again (RN-10).
     * That the new book is the requester's and a different one was checked by the controller (422).
     *
     * @throws BusinessRuleException INVALID_STATUS (not pending, or a donation), COUNTEROFFER_ALREADY_MADE,
     *                               OFFER_LIMIT_REACHED, BOOK_NOT_AVAILABLE or DONATION_ONLY (the new book)
     */
    public function counteroffer(Offer $offer, int $newBookId): Offer
    {
        DB::transaction(function () use ($offer, $newBookId) {
            $locked = $this->lockOffer($offer, [$newBookId]);
            $status = $locked->status->code;

            // The checks - order matters!!
            if (! in_array($status, self::OPEN_STATUSES, true)) {
                throw new BusinessRuleException('INVALID_STATUS', 'Esta solicitud ya no está pendiente.');
            }
            if ($locked->counteroffer_made) {
                throw new BusinessRuleException('COUNTEROFFER_ALREADY_MADE', 'Ya has hecho una contraoferta en esta solicitud.');
            }
            if ($locked->type !== 'trade' || $status !== 'pending') {
                throw new BusinessRuleException('INVALID_STATUS', 'Solo se puede hacer una contraoferta a un trueque pendiente.');
            }

            /** @var Book $newBook */
            $newBook = Book::findOrFail($newBookId);
            $this->ensureOfferable($newBook);
            $this->ensureUnderOfferLimit($newBook, 'Ese libro ya está en '.Offer::MAX_PER_OFFERED_BOOK.' ofertas. Elige otro.');

            $previous = $locked->offeredBook;
            $this->releaseOfferedBook($locked);
            $newBook->forceFill(['status' => 'locked'])->save();

            $locked->forceFill([
                'book_offered_id' => $newBook->id,
                'counteroffer_made' => true,
                'offer_status_id' => $this->statusId('counteroffer'),
                'expires_at' => now()->addDays(Offer::EXPIRY_DAYS),
            ])->save();
            $locked->setRelation('offeredBook', $newBook);

            $card = $locked->messages()->create([
                'type' => 'counteroffer',
                'payload' => ['previous_offered_book_id' => $previous?->id, 'offered_book_id' => $newBook->id],
            ]);
            $this->markReadBy($locked, $locked->requestedBook->user, $card);

            $locked->requester->notify(new CounterofferReceived($locked, (string) $previous?->title));
        });

        return $offer->refresh();
    }

    /**
     * RN-10: nobody answered in 3 days. Called by offers:expire for each offer past its expires_at; it checks
     * again with the offer locked, in case someone answered meanwhile.
     *
     * @return bool whether it expired it
     */
    public function expire(Offer $offer): bool
    {
        return DB::transaction(function () use ($offer) {
            $locked = $this->lockOffer($offer);

            $stillOpen = in_array($locked->status->code, self::OPEN_STATUSES, true);
            if (! $stillOpen || $locked->expires_at === null || now()->lessThan($locked->expires_at)) {
                return false;
            }

            $this->setStatus($locked, 'cancelled');
            $this->releaseOfferedBook($locked);

            $locked->messages()->create(['type' => 'cancelled', 'payload' => ['reason' => 'expired']]);

            $locked->requester->notify(new OfferCancelled($locked, 'expired'));
            $locked->requestedBook->user->notify(new OfferCancelled($locked, 'expired'));

            return true;
        });
    }

    /**
     * RN-15: $blocker has just blocked $other, so every open offer between the two, in either direction, is cancelled
     * and its offered book is free again. Nothing tells $other it was a block: the card has no reason, and the
     * notification only says the request was cancelled. Books first and then offers, as in lockOffer().
     */
    public function cancelOpenBetween(User $blocker, User $other): void
    {
        DB::transaction(function () use ($blocker, $other) {
            $between = fn () => Offer::query()
                ->withStatus(self::OPEN_STATUSES)
                ->where(fn ($q) => $q
                    ->where(fn ($mine) => $mine->sentBy($blocker)->receivedBy($other))
                    ->orWhere(fn ($theirs) => $theirs->sentBy($other)->receivedBy($blocker)));

            foreach ($this->lockAll($between) as $offer) {
                $this->setStatus($offer, 'cancelled');
                $this->releaseOfferedBook($offer);

                $this->markReadBy($offer, $blocker, $offer->messages()->create(['type' => 'cancelled']));

                $other->notify(new OfferCancelled($offer, $offer->isRequester($blocker) ? 'withdrawn' : 'closed'));
            }
        });
    }

    /**
     * $user is gone (suspended or deleted, RN-16 and RN-17), or only their $book is (hidden or withdrawn, RN-18): every
     * ongoing offer it was in is cancelled, the other party's book is free again, and they are told it is no longer
     * available, not why. $user isn't notified here: whoever calls this already tells them, or they did it themselves.
     *
     * An accepted exchange where someone has confirmed the delivery is left alone: the books have changed hands, so
     * cancelling would publish a book its owner no longer has. RN-11 completes it (completeOverdue).
     */
    public function cancelOngoing(User $user, ?Book $book = null): void
    {
        DB::transaction(function () use ($user, $book) {
            foreach ($this->lockAll(fn () => $this->ongoing($user, $book)) as $offer) {
                $this->setStatus($offer, 'cancelled');
                $this->releaseOfferedBook($offer);
                $this->moveReservedBooks($offer, 'available');

                $offer->messages()->create(['type' => 'cancelled', 'payload' => ['reason' => 'unavailable']]);

                $this->otherParty($offer, $user)->notify(new OfferCancelled($offer, 'unavailable'));
            }
        });
    }

    /**
     * Locks $book and every other book in its ongoing offers, in id order like any other operation on offers. For
     * BookService, which checks and changes the book before cancelling them: locking it alone first could deadlock
     * with someone accepting one of those offers.
     */
    public function lockBookAndItsOffers(Book $book): void
    {
        $this->lockBooks([$book->id, ...$this->bookIds($this->ongoing($book->user, $book)->get())]);
    }

    /**
     * The offers $user (or only $book, one of theirs) is in that can still be cancelled.
     *
     * @return Builder<Offer>
     */
    private function ongoing(User $user, ?Book $book = null): Builder
    {
        return Offer::query()
            ->involving($user)
            ->where(fn ($q) => $q
                ->withStatus(self::OPEN_STATUSES)
                ->orWhere(fn ($accepted) => $accepted
                    ->withStatus(['accepted'])
                    ->whereNull('requester_confirmed_at')
                    ->whereNull('owner_confirmed_at')))
            ->when($book !== null, fn ($q) => $q
                ->where(fn ($either) => $either->where('book_requested_id', $book->id)->orWhere('book_offered_id', $book->id)));
    }

    /**
     * The offers of a query, locked: first their books and then the offers, both in id order, as in lockOffer().
     * The query runs again after locking the books, so it only returns the ones that still match.
     *
     * @param  callable(): Builder<Offer>  $query
     * @return Collection<int, Offer>
     */
    private function lockAll(callable $query): Collection
    {
        $this->lockBooks($this->bookIds($query()->get()));

        return $query()->with(['status', 'requester', 'requestedBook.user', 'offeredBook'])->orderBy('id')->lockForUpdate()->get();
    }

    /** @param  list<int>  $ids */
    private function lockBooks(array $ids): void
    {
        Book::whereKey(array_unique($ids))->orderBy('id')->lockForUpdate()->get('id');
    }

    /**
     * @param  Collection<int, Offer>  $offers
     * @return list<int>
     */
    private function bookIds(Collection $offers): array
    {
        return array_values($offers->flatMap(fn (Offer $offer) => [$offer->book_requested_id, $offer->book_offered_id])->filter()->all());
    }

    /**
     * Locks the offer's books (and $extraBookIds) in id order, and then the offer. The books are set as the
     * offer's relations, with their owners, so the checks and the notifications use what was just locked.
     *
     * @param  list<int>  $extraBookIds
     *
     * @throws BusinessRuleException INVALID_STATUS when the offer changed its book meanwhile (a counteroffer)
     */
    private function lockOffer(Offer $offer, array $extraBookIds = []): Offer
    {
        $ids = array_values(array_unique(array_filter([$offer->book_requested_id, $offer->book_offered_id, ...$extraBookIds])));
        $books = Book::with('user')->whereKey($ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');

        $locked = Offer::with(['status', 'requester'])->whereKey($offer->id)->lockForUpdate()->firstOrFail();

        // A counteroffer changed the offered book after we read it: the book we locked isn't this one
        if ($locked->book_offered_id !== $offer->book_offered_id) {
            throw new BusinessRuleException('INVALID_STATUS', 'La solicitud ha cambiado: vuelve a cargarla.');
        }

        $locked->setRelation('requestedBook', $books[$locked->book_requested_id]);
        $locked->setRelation('offeredBook', $locked->book_offered_id !== null ? $books[$locked->book_offered_id] : null);

        return $locked;
    }

    /**
     * Whose turn it is: the owner answers a pending request, the requester a counteroffer. OfferPolicy::respond
     * already checked it, but with the offer read before the lock; this is the same check on the locked one.
     *
     * @throws BusinessRuleException INVALID_STATUS
     */
    private function ensureTurn(Offer $offer, User $actor): void
    {
        $expected = $offer->isRequester($actor) ? 'counteroffer' : 'pending';

        if ($offer->status->code !== $expected) {
            throw new BusinessRuleException('INVALID_STATUS', 'Esta solicitud ya no está pendiente de tu respuesta.');
        }
    }

    /**
     * Before accepting, the exchange is still possible: the requested book can still be asked for (available,
     * or locked in another trade that this one will cancel), the offered one is still locked by this offer,
     * and both people are still active.
     *
     * @throws BusinessRuleException BOOK_NOT_AVAILABLE
     */
    private function ensureStillPossible(Offer $offer): void
    {
        $possible = in_array($offer->requestedBook->status, self::REQUESTABLE_STATUSES, true)
            && ($offer->offeredBook === null || $offer->offeredBook->status === 'locked')
            && $offer->requestedBook->user->status === 'active'
            && $offer->requester->status === 'active';

        if (! $possible) {
            throw new BusinessRuleException('BOOK_NOT_AVAILABLE', 'Este intercambio ya no es posible: uno de los libros o de los usuarios ya no está disponible.');
        }
    }

    /**
     * After accepting: every other open offer that asks for one of the reserved books is rejected (RN-06),
     * and any where one of them was offered is cancelled (RN-07). Each gets its card, says why in its payload,
     * and frees the book it had locked. Whoever was waiting for one of the books is notified, unless they are getting it
     * in the accepted exchange; whoever had offered it gets a single notification for all its offers.
     *
     * @param  list<int>  $bookIds  the books just reserved
     */
    private function closeOffersForReservedBooks(Offer $accepted, array $bookIds): void
    {
        // accept() has locked them already, except those of an offer made at the same time
        $this->lockBooks($this->bookIds($this->othersWith($accepted, $bookIds)->get()));

        $others = $this->othersWith($accepted, $bookIds)
            ->with(['status', 'requester', 'requestedBook.user', 'offeredBook'])
            ->orderBy('id')
            ->lockForUpdate()
            ->get();
        $cancelled = [];

        foreach ($others as $other) {
            $rejected = in_array($other->book_requested_id, $bookIds, true);

            $this->setStatus($other, $rejected ? 'rejected' : 'cancelled');
            // A reserved book is not locked any more, so only the other books go back to available
            $this->releaseOfferedBook($other);

            $other->messages()->create(['type' => $rejected ? 'rejected' : 'cancelled', 'payload' => ['reason' => 'book_reserved']]);

            $reservedBookId = $rejected ? $other->book_requested_id : $other->book_offered_id;
            $newOwnerId = $reservedBookId === $accepted->book_requested_id ? $accepted->requester_id : $accepted->requestedBook->user_id;
            $waiting = $rejected ? $other->requester : $other->requestedBook->user;

            if ($waiting->id !== $newOwnerId) {
                $waiting->notify($rejected ? new OfferRejected($other, 'book_reserved') : new OfferCancelled($other, 'book_reserved'));
            }
            if (! $rejected) {
                $cancelled[$reservedBookId][] = $other;
            }
        }

        foreach ($cancelled as $offers) {
            $offers[0]->requester->notify(new OtherOffersCancelled($accepted, $offers[0]->offeredBook, count($offers)));
        }
    }

    /**
     * The other open offers that ask for one of these books or offer it.
     *
     * @param  list<int|null>  $bookIds
     * @return Builder<Offer>
     */
    private function othersWith(Offer $offer, array $bookIds): Builder
    {
        $ids = array_filter($bookIds);

        return Offer::query()
            ->whereKeyNot($offer->id)
            ->withStatus(self::OPEN_STATUSES)
            ->where(fn ($q) => $q->whereIn('book_requested_id', $ids)->orWhereIn('book_offered_id', $ids));
    }

    /**
     * The book offered in it is available again, unless it is still offered in another open offer (RN-07).
     * The book must already be locked in this transaction, so no offer can be made with it meanwhile.
     */
    private function releaseOfferedBook(Offer $offer): void
    {
        if ($offer->book_offered_id === null) {
            return;
        }

        $stillOffered = Offer::query()
            ->whereKeyNot($offer->id)
            ->where('book_offered_id', $offer->book_offered_id)
            ->withStatus(self::OPEN_STATUSES)
            ->exists();

        if (! $stillOffered) {
            Book::whereKey($offer->book_offered_id)->where('status', 'locked')->update(['status' => 'available']);
        }
    }

    /** Completed: the books are delivered (out of the catalogue), and both parties can rate each other. Returns the card. */
    private function complete(Offer $offer, bool $automatic = false): Message
    {
        $this->setStatus($offer, 'completed');
        $this->moveReservedBooks($offer, 'delivered');

        $card = $offer->messages()->create(['type' => 'completed', 'payload' => $automatic ? ['reason' => 'auto_completed'] : null]);

        $offer->requester->notify(new ExchangeCompleted($offer, $automatic));
        $offer->requestedBook->user->notify(new ExchangeCompleted($offer, $automatic));

        return $card;
    }

    /** The books of an accepted exchange. Only the reserved ones: a book an admin has hidden meanwhile stays hidden. */
    private function moveReservedBooks(Offer $offer, string $status): void
    {
        Book::whereKey(array_filter([$offer->book_requested_id, $offer->book_offered_id]))
            ->where('status', 'reserved')
            ->update(['status' => $status]);
    }

    private function setStatus(Offer $offer, string $code): void
    {
        $offer->forceFill(['offer_status_id' => $this->statusId($code)])->save();
        $offer->unsetRelation('status');
    }

    private function statusId(string $code): int
    {
        return $this->statusIds[$code] ??= (int) OfferStatus::where('code', $code)->value('id');
    }

    /** Whoever acted has seen their own card: it doesn't count as unread for them. */
    private function markReadBy(Offer $offer, User $actor, Message $card): void
    {
        $column = $offer->isRequester($actor) ? 'requester_last_read_at' : 'owner_last_read_at';

        $offer->forceFill([$column => $card->created_at])->save();
    }

    /** The other side of the exchange from $actor. */
    private function otherParty(Offer $offer, User $actor): User
    {
        return $offer->isRequester($actor) ? $offer->requestedBook->user : $offer->requester;
    }

    /**
     * RN-02: nobody can ask for their own book.
     *
     * @throws BusinessRuleException OWN_BOOK
     */
    private function ensureNotOwnBook(User $requester, Book $requested): void
    {
        if ($requester->id === $requested->user_id) {
            throw new BusinessRuleException('OWN_BOOK', 'No puedes solicitar tu propio libro.');
        }
    }

    /**
     * RN-15: a block in either direction (the owner blocked me, or I blocked the owner).
     *
     * @throws BusinessRuleException USER_BLOCKED
     */
    private function ensureNotBlocked(User $requester, User $owner): void
    {
        $blocked = Block::where(fn ($q) => $q->where('user_blocker_id', $owner->id)->where('user_blocked_id', $requester->id))
            ->orWhere(fn ($q) => $q->where('user_blocker_id', $requester->id)->where('user_blocked_id', $owner->id))
            ->exists();

        if ($blocked) {
            throw new BusinessRuleException('USER_BLOCKED', 'No puedes solicitar libros a este usuario.');
        }
    }

    /**
     * The requested book can be asked for: available or locked (RN-07), and its owner is active
     * (a suspended or deleted owner's books aren't shown anywhere).
     *
     * @throws BusinessRuleException BOOK_NOT_AVAILABLE
     */
    private function ensureRequestable(Book $requested): void
    {
        if (! in_array($requested->status, self::REQUESTABLE_STATUSES, true) || $requested->user->status !== 'active') {
            throw new BusinessRuleException('BOOK_NOT_AVAILABLE', 'Este libro ya no está disponible.');
        }
    }

    /**
     * RN-04: a donation only for books marked «Donación» (is_donation).
     * Only called for a donation, so the offer's type doesn't need checking here.
     *
     * @throws BusinessRuleException TRADE_ONLY
     */
    private function ensureDonationAllowed(Book $requested): void
    {
        if (! $requested->is_donation) {
            throw new BusinessRuleException('TRADE_ONLY', 'Este libro es solo para intercambios.');
        }
    }

    /**
     * RN-04: a donation book can only be donated, never traded.
     *
     * @throws BusinessRuleException DONATION_ONLY
     */
    private function ensureTradeAllowed(Book $requested): void
    {
        if ($requested->is_donation) {
            throw new BusinessRuleException('DONATION_ONLY', 'Este libro es solo para donación.');
        }
    }

    /**
     * The same person can't have two open requests (pending or counteroffer) for the same book, of any type.
     *
     * @throws BusinessRuleException OFFER_ALREADY_PENDING
     */
    private function ensureNoOpenOffer(User $requester, Book $requested): void
    {
        $alreadyOpen = $requester->offers()
            ->where('book_requested_id', $requested->id)
            ->whereHas('status', fn ($q) => $q->whereIn('code', self::OPEN_STATUSES))
            ->exists();

        if ($alreadyOpen) {
            throw new BusinessRuleException('OFFER_ALREADY_PENDING', 'Ya tienes una solicitud abierta para este libro.');
        }
    }

    /**
     * The book I offer is available or already offered in another trade (locked, RN-07), and not a donation.
     * (That it is mine was already checked by StoreOfferRequest.)
     *
     * @throws BusinessRuleException BOOK_NOT_AVAILABLE or DONATION_ONLY
     */
    private function ensureOfferable(Book $offered): void
    {
        if (! in_array($offered->status, self::REQUESTABLE_STATUSES, true)) {
            throw new BusinessRuleException('BOOK_NOT_AVAILABLE', 'Ese libro no está disponible para ofrecerlo.');
        }

        if ($offered->is_donation) {
            throw new BusinessRuleException('DONATION_ONLY', 'Ese libro es solo para donación: no se puede ofrecer a cambio de otro.');
        }
    }

    /**
     * RN-07: a book can be offered in up to 10 open offers at once. The book is locked, so two offers made at the
     * same time can't both take the last place.
     *
     * @throws BusinessRuleException OFFER_LIMIT_REACHED
     */
    private function ensureUnderOfferLimit(Book $offered, string $message): void
    {
        $open = Offer::query()->where('book_offered_id', $offered->id)->withStatus(self::OPEN_STATUSES)->count();

        if ($open >= Offer::MAX_PER_OFFERED_BOOK) {
            throw new BusinessRuleException('OFFER_LIMIT_REACHED', $message);
        }
    }
}
