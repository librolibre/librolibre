<?php

namespace App\Notifications;

use App\Models\Offer;
use App\Models\Rating;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * To each party, once both have rated (RN-13, #71): the rating they received can be seen now.
 */
class RatingPublished extends Notification
{
    use Queueable;

    /** @param  Rating  $rating  the one $notifiable received, written by $rater */
    public function __construct(
        private readonly Offer $offer,
        private readonly User $rater,
        private readonly Rating $rating,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * What they see in the notification list; the link opens their own profile, where the rating is.
     *
     * @return array{type: string, text: string, link: array{resource: string, id: int}}
     */
    public function toArray(object $notifiable): array
    {
        $stars = $this->rating->score.($this->rating->score === 1 ? ' estrella' : ' estrellas');

        return [
            'type' => 'rating_published',
            'text' => $this->rater->username.' te ha valorado con '.$stars.' por el intercambio de «'.$this->offer->requestedBook->title.'».',
            'link' => ['resource' => 'profile', 'id' => $this->rating->user_rated_id],
        ];
    }
}
