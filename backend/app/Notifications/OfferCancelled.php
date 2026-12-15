<?php

namespace App\Notifications;

use App\Models\Offer;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * To the owner, when the requester cancels a pending request (#65).
 */
class OfferCancelled extends Notification
{
    use Queueable;

    public function __construct(
        private readonly Offer $offer,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * What the owner sees in the notification list; the link opens the offer.
     *
     * @return array{type: string, text: string, link: array{resource: string, id: int}}
     */
    public function toArray(object $notifiable): array
    {
        $requester = $this->offer->requester->username;
        $requestedBook = $this->offer->requestedBook->title;

        return [
            'type' => 'offer_cancelled',
            'text' => $requester.' ha cancelado su solicitud de «'.$requestedBook.'».',
            'link' => ['resource' => 'offer', 'id' => $this->offer->id],
        ];
    }
}
