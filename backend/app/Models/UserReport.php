<?php

namespace App\Models;

use Database\Factories\UserReportFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// reporter_user_id, status, strike_added and the resolution fields are set by our code.
/**
 * @property-read User $reporter
 * @property-read User $reported
 * @property-read User|null $resolver
 * @property-read Offer|null $offer
 * @property-read ReportReason $reason
 */
#[Fillable([
    'reported_user_id',
    'offer_id',
    'reason_id',
    'description',
])]
class UserReport extends Model
{
    /** @use HasFactory<UserReportFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'strike_added' => 'boolean',
            'resolved_at' => 'datetime',
        ];
    }

    /**
     * Everything AdminReportResource shows, so a page of reports is a fixed number of queries.
     *
     * @return array<int|string, mixed>
     */
    public static function adminRelations(): array
    {
        return [
            'reporter',
            'resolver',
            'reason',
            'reported' => fn ($user) => $user->with('profile')->withCount('books')->withAvg('ratingsReceived', 'score'),
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function reported(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function resolver(): BelongsTo           // Who solved it?
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    /** @return BelongsTo<Offer, $this> */
    public function offer(): BelongsTo
    {
        return $this->belongsTo(Offer::class);
    }

    /** @return BelongsTo<ReportReason, $this> */
    public function reason(): BelongsTo
    {
        return $this->belongsTo(ReportReason::class, 'reason_id');
    }
}
