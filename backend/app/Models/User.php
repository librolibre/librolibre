<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

#[Fillable([
    'username',
    'email',
    'google_id',
    'photo_path',
    'description',
    'postal_code',
    'latitude',
    'longitude',
    'privacy_accepted_at',
])]
#[Hidden(['google_id'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /** With this many strikes the account is suspended (RN-26). */
    public const MAX_STRIKES = 3;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'privacy_accepted_at' => 'datetime',
            'latitude' => 'decimal:2',
            'longitude' => 'decimal:2',
        ];
    }

    /** @return BelongsTo<Profile, $this> */
    public function profile(): BelongsTo
    {
        return $this->belongsTo(Profile::class);
    }

    // An admin is a user whose profile has the code "admin" (RN-19).
    // The only place this rule lives: the admin Gate and the suspension rules use it.
    public function isAdmin(): bool
    {
        return $this->profile?->code === 'admin';
    }

    /** @return BelongsToMany<Language, $this> */
    public function languages(): BelongsToMany
    {
        return $this->belongsToMany(Language::class);
    }

    /** @return HasMany<Book, $this> */
    public function books(): HasMany
    {
        return $this->hasMany(Book::class);
    }

    // Offers this user has sent
    /** @return HasMany<Offer, $this> */
    public function offers(): HasMany
    {
        return $this->hasMany(Offer::class, 'requester_id');
    }

    // Users this user has blocked
    /** @return BelongsToMany<User, $this> */
    public function blockedUsers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'blocks', 'user_blocker_id', 'user_blocked_id')->withTimestamps();
    }

    // Ratings other users have given to this user
    /** @return HasMany<Rating, $this> */
    public function ratingsReceived(): HasMany
    {
        return $this->hasMany(Rating::class, 'user_rated_id');
    }

    // The ratings received that are public (RN-13): what profiles, books and GET /me show.
    // The admin panel still uses ratingsReceived (all of them)
    /** @return HasMany<Rating, $this> */
    public function publishedRatingsReceived(): HasMany
    {
        return $this->ratingsReceived()->published();
    }

    // Reports other users have made about this user (not the ones they made)
    /** @return HasMany<UserReport, $this> */
    public function reportsReceived(): HasMany
    {
        return $this->hasMany(UserReport::class, 'reported_user_id');
    }

    // Actions this admin has taken in the admin panel (admin_actions.admin_id)
    /** @return HasMany<AdminAction, $this> */
    public function adminActions(): HasMany
    {
        return $this->hasMany(AdminAction::class, 'admin_id');
    }

    // Acciones de administración sobre esta cuenta - Laurence
    /** @return HasMany<AdminAction, $this> */
    public function actionsReceived(): HasMany
    {
        return $this->hasMany(AdminAction::class, 'target_id')
            ->where('target_type', 'user');
    }

    // Same count as completedExchangesCount(), as an exchanges_count column in the same query:
    // lists of users (the catalog's owners) avoid one query per user.
    public function scopeWithExchangesCount(Builder $query): void
    {
        $query->addSelect(['exchanges_count' => Offer::query()
            ->selectRaw('count(*)')
            ->whereHas('status', fn ($status) => $status->where('code', 'completed'))
            ->where(fn ($offer) => $offer
                ->whereColumn('offers.requester_id', 'users.id')
                ->orWhereHas('requestedBook', fn ($book) => $book->whereColumn('books.user_id', 'users.id'))),
        ]);
    }

    /**
     * Adds blocked_me: whether this user has blocked $viewer, in the same query (the mirror of blocked_by_me).
     * hasBlocked() reads it instead of one query per user, e.g. for the people in a page of offers.
     *
     * @param  Builder<User>  $query
     */
    public function scopeWithBlockedMe(Builder $query, User $viewer): void
    {
        $query->addSelect(['blocked_me' => Block::query()
            ->selectRaw('count(*) > 0')
            ->where('user_blocked_id', $viewer->id)
            ->whereColumn('user_blocker_id', 'users.id'),
        ]);
    }

    /**
     * Whether this user has blocked $other. Uses blocked_me when the query preloaded it (withBlockedMe),
     * which is always for the logged-in user, so $other must be that same user.
     */
    public function hasBlocked(User $other): bool
    {
        return array_key_exists('blocked_me', $this->getAttributes())
            ? (bool) $this->getAttribute('blocked_me')
            : $this->blockedUsers()->whereKey($other->id)->exists();
    }

    /**
     * Approximate distance in km to another user (haversine, the same formula as the catalogue's SQL),
     * or null if either of the two has no location. The coordinates are already rounded to about 1 km.
     */
    public function distanceTo(User $other): ?float
    {
        if ($this->latitude === null || $this->longitude === null || $other->latitude === null || $other->longitude === null) {
            return null;
        }

        [$lat1, $lng1, $lat2, $lng2] = array_map(
            fn ($degrees) => deg2rad((float) $degrees),
            [$this->latitude, $this->longitude, $other->latitude, $other->longitude],
        );

        $a = sin(($lat2 - $lat1) / 2) ** 2 + cos($lat1) * cos($lat2) * sin(($lng2 - $lng1) / 2) ** 2;

        // min: rounding can push $a just past 1 and asin would give NAN
        return 2 * 6371 * asin(sqrt(min(1.0, $a)));
    }

    public function completedExchangesCount(): int
    {
        return Offer::whereHas('status', fn ($query) => $query->where('code', 'completed'))
            ->where(fn ($query) => $query
                ->where('requester_id', $this->id)
                ->orWhereHas('requestedBook', fn ($book) => $book->where('user_id', $this->id)))
            ->count();
    }
}
