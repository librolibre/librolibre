<?php

namespace App\Notifications;

use App\Models\Offer;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * To the other party, when an offer is accepted (#57): the requester, when the owner accepts a pending request;
 * the owner, when the requester accepts their counteroffer.
 */
class OfferAccepted extends Notification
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
     * What they see in the notification list; the link opens the offer.
     *
     * @return array{type: string, text: string, link: array{resource: string, id: int}}
     */
    public function toArray(object $notifiable): array
    {
        $requestedBook = $this->offer->requestedBook->title;

        $text = $notifiable->getKey() === $this->offer->requester_id
            ? $this->offer->requestedBook->user->username.' ha aceptado tu solicitud de «'.$requestedBook.'».'
            : $this->offer->requester->username.' ha aceptado tu contraoferta: «'.$requestedBook.'» a cambio de «'
                .$this->offer->offeredBook?->title.'».';

        return [
            'type' => 'offer_accepted',
            'text' => $text,
            'link' => ['resource' => 'offer', 'id' => $this->offer->id],
        ];
    }
}
