<?php

namespace App\Notifications;

use App\Models\Offer;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * To both parties, when the exchange is completed (#63): both confirmed the delivery, or only one did and
 * 3 days passed (RN-11). It invites them to rate each other (#71).
 */
class ExchangeCompleted extends Notification
{
    use Queueable;

    public function __construct(
        private readonly Offer $offer,
        private readonly bool $automatic = false,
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
        $other = $notifiable->getKey() === $this->offer->requester_id ? $this->offer->requestedBook->user : $this->offer->requester;

        return [
            'type' => 'exchange_completed',
            'text' => 'El intercambio de «'.$this->offer->requestedBook->title.'» se ha completado'
                .($this->automatic ? ': pasaron '.Offer::DELIVERY_DAYS.' días desde la primera confirmación' : '')
                .'. Ya puedes valorar a '.$other->username.'.',
            'link' => ['resource' => 'offer', 'id' => $this->offer->id],
        ];
    }
}
