<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\Block;
use App\Models\Book;
use App\Models\Offer;
use App\Models\OfferStatus;
use App\Models\User;
use App\Notifications\OfferReceived;
use Illuminate\Support\Facades\DB;

/**
 * Creating offers: trades (#55) and donation requests (#59).
 * StoreOfferRequest checks the shape of the request (422); the business rules live here (409).
 * Laravel injects it into the controllers by type-hint (no constructor needed).
 */
class OfferService
{
    private const REQUESTABLE_STATUSES = ['available', 'locked'];

    private const OPEN_STATUSES = ['pending', 'counteroffer'];

    public function create(User $requester, array $data): Offer
    {
        $offer = DB::transaction(function () use ($requester, $data) {
            // The requested book and, in a trade, the offered one: locked in one query, in id order (no deadlocks)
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
            }
            $this->ensureNoOpenOffer($requester, $requested);
            if ($offered !== null) {
                $this->ensureOfferable($offered);
            }

            $offer = $requester->offers()->make([
                'type' => $data['type'],
                'book_requested_id' => $data['requested_book_id'],
                'book_offered_id' => $data['offered_book_id'] ?? null,
                'message' => $data['message'] ?? null,
            ]);
            $offer->forceFill(['offer_status_id' => OfferStatus::where('code', 'pending')->value('id')])->save();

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
     * RN-02: nobody can ask for their own book.
     *
     * @throws BusinessRuleException OWN_BOOK
     */
    private function ensureNotOwnBook(User $requester, Book $requested): void
    {
        // if ($requester->id === $requested->user_id) {
        //     throw new BusinessRuleException('INVALID_STATUS', 'No puedes solicitar tu propio libro.');
        // }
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
        // Block::where((fn ($q) => 'user_blocker_id' === $owner && 'user_blocked_id' === $requester) ||
        // (fn ($q) => 'user_blocker_id' === $requester && 'user_blocked_id' === $owner))->exists();

        // Each closure adds its pair of conditions to the query; the database compares the ids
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
        // $requested->offers()->whereNot('status', '=', 'REQUESTABLE_STATUSES') || $requested->user->status !== 'active';

        // The status is the book's own column (already loaded and locked), not something in its offers
        if (! in_array($requested->status, self::REQUESTABLE_STATUSES, true) || $requested->user->status !== 'active') {
            throw new BusinessRuleException('BOOK_NOT_AVAILABLE', 'Este libro ya no está disponible.');
        }
    }

    /**
     * RN-04: a donation only for books marked «Trueque y donación» (is_donation).
     * Only called for a donation, so the offer's type doesn't need checking here.
     *
     * @throws BusinessRuleException TRADE_ONLY
     */
    private function ensureDonationAllowed(Book $requested): void
    {
        // // type is donation and ! $requested->is_donation.
        // if ($requested->type !== 'donation' && $requested->is_donation) {
        //     throw new BusinessRuleException('INVALID_STATUS', 'Este libro es solo para intercambios');
        // }
        if (! $requested->is_donation) {
            throw new BusinessRuleException('TRADE_ONLY', 'Este libro es solo para intercambios.');
        }
    }

    /**
     * The same person can't have two open requests (pending or counteroffer) for the same book, of any type.
     *
     * @throws BusinessRuleException OFFER_ALREADY_PENDING
     */
    private function ensureNoOpenOffer(User $requester, Book $requested): void
    {
        // $requester->offers()->where('book_requested_id', $requested) ->whereHas('status', fn ($q) => $q->whereIn('code', OPEN_STATUSES))->exists();

        $alreadyOpen = $requester->offers()
            ->where('book_requested_id', $requested->id)
            ->whereHas('status', fn ($q) => $q->whereIn('code', self::OPEN_STATUSES))
            ->exists();

        if ($alreadyOpen) {
            throw new BusinessRuleException('OFFER_ALREADY_PENDING', 'Ya tienes una solicitud abierta para este libro.');
        }
    }

    /**
     * The book I offer is available: locked means it is already in another trade (RN-07).
     * (That it is mine was already checked by StoreOfferRequest.)
     *
     * @throws BusinessRuleException BOOK_LOCKED or BOOK_NOT_AVAILABLE
     */
    private function ensureOfferable(Book $offered): void
    {
        if ($offered->status === 'locked') {
            throw new BusinessRuleException('BOOK_LOCKED', 'Ese libro ya está ofrecido en otro intercambio pendiente.');
        }

        if ($offered->status !== 'available') {
            throw new BusinessRuleException('BOOK_NOT_AVAILABLE', 'Ese libro no está disponible para ofrecerlo.');
        }
    }
}
