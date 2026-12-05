<?php

namespace App\Models;

use Database\Factories\RatingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// offer_id, user_rater_id and user_rated_id are set by our code, never by the request.
/**
 * Not a column: Rating::withIsPublished() adds it to each rating (RN-13).
 *
 * @property-read bool|null $is_published
 */
#[Fillable(['score', 'comment'])]
class Rating extends Model
{
    /** @use HasFactory<RatingFactory> */
    use HasFactory;

    /**
     * RN-13: a rating is published once the person rated has rated back in the same exchange.
     * Until then nobody sees it: not in the lists and not in the averages (it could be worked out from the change).
     */
    private const RATED_BACK = 'exists (select 1 from ratings as reply'
        .' where reply.offer_id = ratings.offer_id and reply.user_rater_id = ratings.user_rated_id)';

    /** Only published ratings (RN-13). Also works inside withAvg/withCount on a relation. */
    public function scopePublished(Builder $query): void
    {
        $query->whereRaw(self::RATED_BACK);
    }

    /** Adds is_published (true/false) to each rating, in the same query. */
    public function scopeWithIsPublished(Builder $query): void
    {
        $query->select('ratings.*')->selectRaw(self::RATED_BACK.' as is_published');
    }

    /** @return BelongsTo<Offer, $this> */
    public function offer(): BelongsTo
    {
        return $this->belongsTo(Offer::class);
    }

    /** @return BelongsTo<User, $this> */
    public function rater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_rater_id');
    }

    /** @return BelongsTo<User, $this> */
    public function rated(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_rated_id');
    }
}
