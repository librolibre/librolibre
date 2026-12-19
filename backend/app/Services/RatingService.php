<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\Offer;
use App\Models\Rating;
use App\Models\User;
use App\Notifications\RatingPublished;
use Illuminate\Support\Facades\DB;

/**
 * Rating the other person after an exchange (#71, RF-30). OfferPolicy::participate already checked the rater is a party.
 */
class RatingService
{
    /**
     * Saves $rater's rating of the other party. It stays hidden until both have rated (RN-13, Rating::published);
     * the second one publishes the two at once, and then both are notified.
     *
     * @throws BusinessRuleException INVALID_STATUS, ALREADY_RATED (RN-12)
     */
    public function rate(Offer $offer, User $rater, int $score, ?string $comment): Rating
    {
        return DB::transaction(function () use ($offer, $rater, $score, $comment) {
            // Locked: if both rate at once, the second one sees the first and publishes them
            $locked = Offer::with(['status', 'requester', 'requestedBook.user'])->lockForUpdate()->findOrFail($offer->id);

            if ($locked->status->code !== 'completed') {
                throw new BusinessRuleException('INVALID_STATUS', 'Solo puedes valorar un intercambio completado.');
            }
            if ($locked->ratings()->where('user_rater_id', $rater->id)->exists()) {
                throw new BusinessRuleException('ALREADY_RATED', 'Ya has valorado este intercambio.');
            }

            $other = $locked->isRequester($rater) ? $locked->requestedBook->user : $locked->requester;

            $rating = $locked->ratings()->make(['score' => $score, 'comment' => $comment]);
            $rating->forceFill(['user_rater_id' => $rater->id, 'user_rated_id' => $other->id])->save();

            // The card says someone has rated, not the score. The rater has seen it
            $card = $locked->messages()->create(['type' => 'rated']);
            $column = $locked->isRequester($rater) ? 'requester_last_read_at' : 'owner_last_read_at';
            $locked->forceFill([$column => $card->created_at])->save();

            $received = $locked->ratings()->where('user_rater_id', $other->id)->first();
            if ($received !== null) {
                $other->notify(new RatingPublished($locked, $rater, $rating));
                $rater->notify(new RatingPublished($locked, $other, $received));
            }

            return Rating::withIsPublished()->with('rater')->findOrFail($rating->id);
        });
    }
}
