<?php

namespace App\Notifications;

use App\Models\Offer;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * To the party who hasn't confirmed the delivery yet, when the other one does (#63).
 */
class DeliveryPending extends Notification
{
    use Queueable;

    public function __construct(
        private readonly Offer $offer,
        private readonly User $confirmedBy,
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
        return [
            'type' => 'delivery_pending',
            'text' => $this->confirmedBy->username.' ha confirmado la entrega de «'.$this->offer->requestedBook->title
                .'». Confírmala tú también; si no, se completará sola en '.Offer::DELIVERY_DAYS.' días.',
            'link' => ['resource' => 'offer', 'id' => $this->offer->id],
        ];
    }
}
