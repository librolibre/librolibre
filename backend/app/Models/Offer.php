<?php

namespace App\Models;

use Database\Factories\OfferFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

// requester_id, offer_status_id, counteroffer_made and the dates are set by our code, never by the request.
#[Fillable(['type', 'book_requested_id', 'book_offered_id', 'message'])]
class Offer extends Model
{
    /** @use HasFactory<OfferFactory> */
    use HasFactory;

    /** RN-10: days an open offer waits for an answer (from when it was made, or from the counteroffer). */
    public const EXPIRY_DAYS = 3;

    /** RN-07: how many open offers the same book can be offered in at once. */
    public const MAX_PER_OFFERED_BOOK = 10;

    /** Days after which an exchange only one party confirmed is completed anyway (RN-11). */
    public const DELIVERY_DAYS = 3;

    /** Still waiting for an answer: they can be accepted, rejected or expire. */
    public const OPEN_STATUSES = ['pending', 'counteroffer'];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'counteroffer_made' => 'boolean',
            'expires_at' => 'datetime',
            'owner_confirmed_at' => 'datetime',
            'requester_confirmed_at' => 'datetime',
            'owner_last_read_at' => 'datetime',
            'requester_last_read_at' => 'datetime',
        ];
    }

    /** The user who made the request. */
    public function isRequester(User $user): bool
    {
        return $this->requester_id === $user->id;
    }

    /** The owner of the requested book: there is no owner column, the book says who it is. */
    public function isOwner(User $user): bool
    {
        return $this->requestedBook->user_id === $user->id;
    }

    /** One of the two sides of the exchange (an admin who only looks is not). */
    public function isParty(User $user): bool
    {
        return $this->isRequester($user) || $this->isOwner($user);
    }

    /**
     * Everything OfferResource shows: status, last message, requester and both books with their card relations
     * (Book::withCardRelations), so a page of offers is a fixed number of queries.
     * For a query use withResourceRelations(); for an offer already loaded, $offer->load(Offer::resourceRelations($viewer)).
     *
     * @return array<int|string, mixed>
     */
    public static function resourceRelations(User $viewer): array
    {
        return [
            'status',
            'lastMessage',
            'requester' => fn ($user) => $user->withBlockedMe($viewer),
            'requestedBook' => fn ($book) => $book->withCardRelations($viewer),
            'offeredBook' => fn ($book) => $book->withCardRelations($viewer),
        ];
    }

    /**
     * @param  Builder<Offer>  $query
     */
    public function scopeWithResourceRelations(Builder $query, User $viewer): void
    {
        $query->with(self::resourceRelations($viewer));
    }

    /**
     * Offers the user made (they are the requester).
     *
     * @param  Builder<Offer>  $query
     */
    public function scopeSentBy(Builder $query, User $user): void
    {
        $query->where('requester_id', $user->id);
    }

    /**
     * Offers for the user's books (they own the requested book).
     *
     * @param  Builder<Offer>  $query
     */
    public function scopeReceivedBy(Builder $query, User $user): void
    {
        $query->whereHas('requestedBook', fn (Builder $book) => $book->where('user_id', $user->id));
    }

    /**
     * Offers where the user is either side. The OR is grouped, so later conditions apply to both sides.
     *
     * @param  Builder<Offer>  $query
     */
    public function scopeInvolving(Builder $query, User $user): void
    {
        $query->where(fn (Builder $either) => $either->sentBy($user)->orWhere(fn (Builder $received) => $received->receivedBy($user)));
    }

    /**
     * Offers in one of these statuses, by code (pending, counteroffer, accepted…).
     *
     * @param  Builder<Offer>  $query
     * @param  list<string>  $codes
     */
    public function scopeWithStatus(Builder $query, array $codes): void
    {
        $query->whereHas('status', fn (Builder $status) => $status->whereIn('code', $codes));
    }

    /**
     * Offers without messages go last (PostgreSQL puts nulls first in a descending order).
     *
     * @param  Builder<Offer>  $query
     */
    public function scopeLatestMessageFirst(Builder $query): void
    {
        $query->withMax('messages as last_message_id', 'id')->orderByRaw('last_message_id desc nulls last');
    }

    /**
     * Adds unread_messages: messages the viewer did not send (system cards included) after their last read,
     * or all of them if they never opened the chat. Which last-read column applies depends on each row
     * (requester or owner), hence the CASE. Read by OfferResource instead of one query per offer.
     *
     * @param  Builder<Offer>  $query
     */
    public function scopeWithUnreadCount(Builder $query, User $viewer): void
    {
        $lastRead = 'case when offers.requester_id = ? then offers.requester_last_read_at else offers.owner_last_read_at end';

        $query->withCount(['messages as unread_messages' => fn (Builder $messages) => $messages
            ->where(fn ($q) => $q->whereNull('user_sender_id')->orWhere('user_sender_id', '!=', $viewer->id))
            ->where(fn ($q) => $q
                ->whereRaw("($lastRead) is null", [$viewer->id])
                ->orWhereRaw("messages.created_at > ($lastRead)", [$viewer->id])),
        ]);
    }

    /**
     * Adds rated_by_me: whether the viewer has already rated this exchange (RN-12). Read by OfferResource (can_rate)
     * instead of one query per offer.
     *
     * @param  Builder<Offer>  $query
     */
    public function scopeWithRatedByMe(Builder $query, User $viewer): void
    {
        $query->withExists(['ratings as rated_by_me' => fn (Builder $ratings) => $ratings->where('user_rater_id', $viewer->id)]);
    }

    /** @return BelongsTo<User, $this> */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requester_id');
    }

    /** @return BelongsTo<Book, $this> */
    public function requestedBook(): BelongsTo
    {
        return $this->belongsTo(Book::class, 'book_requested_id');
    }

    /** @return BelongsTo<Book, $this> */
    public function offeredBook(): BelongsTo
    {
        return $this->belongsTo(Book::class, 'book_offered_id');
    }

    /** @return BelongsTo<OfferStatus, $this> */
    public function status(): BelongsTo
    {
        return $this->belongsTo(OfferStatus::class, 'offer_status_id');
    }

    /** @return HasMany<Message, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    /** @return HasOne<Message, $this> */
    public function lastMessage(): HasOne
    {
        return $this->hasOne(Message::class)->latestOfMany();
    }

    /** @return HasMany<Rating, $this> */
    public function ratings(): HasMany
    {
        return $this->hasMany(Rating::class);
    }
}
