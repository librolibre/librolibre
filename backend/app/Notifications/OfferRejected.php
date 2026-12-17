<?php

namespace App\Notifications;

use App\Models\Offer;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * An offer was rejected (#57). $reason says why, and so who gets it:
 * - rejected: the other party rejected it; to the requester when the owner rejects a pending request,
 *   to the owner when the requester rejects their counteroffer.
 * - book_reserved: the requested book was just reserved in another exchange (RN-06); to the requester.
 */
class OfferRejected extends Notification
{
    use Queueable;

    /**
     * @param  'rejected'|'book_reserved'  $reason
     */
    public function __construct(
        private readonly Offer $offer,
        private readonly string $reason = 'rejected',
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

        $text = match (true) {
            $this->reason === 'book_reserved' => '«'.$requestedBook.'» ya está reservado en otro intercambio, así que tu solicitud se ha cerrado.',
            $notifiable->getKey() === $this->offer->requester_id => $this->offer->requestedBook->user->username
                .' ha rechazado tu solicitud de «'.$requestedBook.'».',
            default => $this->offer->requester->username.' ha rechazado tu contraoferta por «'.$requestedBook.'».',
        };

        return [
            'type' => 'offer_rejected',
            'text' => $text,
            'link' => ['resource' => 'offer', 'id' => $this->offer->id],
        ];
    }
}
