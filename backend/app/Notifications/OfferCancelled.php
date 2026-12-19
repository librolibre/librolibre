<?php

namespace App\Notifications;

use App\Models\Offer;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * An offer was cancelled. $reason says why, and so who gets it:
 * - withdrawn: the requester cancelled their pending request (#65); to the owner.
 * - book_reserved: the book offered in it was just reserved in another exchange (RN-07, #57); to the owner.
 * - expired: nobody answered in 3 days (RN-10, #57); to both parties.
 * - exchange: one of the parties cancelled the accepted exchange (#63); to the other one.
 * - unavailable: the other party's account or book is gone (RN-16 to RN-18, #182), without saying why.
 * - closed: the owner blocked the requester (RN-15, #73); to the requester, without saying why.
 */
class OfferCancelled extends Notification
{
    use Queueable;

    /**
     * @param  'withdrawn'|'book_reserved'|'expired'|'exchange'|'unavailable'|'closed'  $reason
     */
    public function __construct(
        private readonly Offer $offer,
        private readonly string $reason = 'withdrawn',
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
        $requester = $this->offer->requester->username;
        $requestedBook = $this->offer->requestedBook->title;

        $text = match ($this->reason) {
            'book_reserved' => $requester.' ya ha reservado «'.$this->offer->offeredBook?->title.'» en otro intercambio, '
                .'así que su solicitud de «'.$requestedBook.'» se ha cancelado.',
            'expired' => $notifiable->getKey() === $this->offer->requester_id
                ? 'Tu solicitud de «'.$requestedBook.'» ha caducado: pasaron '.Offer::EXPIRY_DAYS.' días sin respuesta.'
                : 'La solicitud de '.$requester.' por «'.$requestedBook.'» ha caducado: pasaron '.Offer::EXPIRY_DAYS.' días sin respuesta.',
            'exchange' => ($notifiable->getKey() === $this->offer->requester_id ? $this->offer->requestedBook->user->username : $requester)
                .' ha cancelado el intercambio de «'.$requestedBook.'».',
            'unavailable' => $this->unavailableText($notifiable->getKey() === $this->offer->requester_id),
            'closed' => 'Tu solicitud de «'.$requestedBook.'» se ha cancelado.',
            default => $requester.' ha cancelado su solicitud de «'.$requestedBook.'».',
        };

        return [
            'type' => 'offer_cancelled',
            'text' => $text,
            'link' => ['resource' => 'offer', 'id' => $this->offer->id],
        ];
    }

    /** The book they were going to receive is the one that is gone. The owner of a donation wasn't receiving any. */
    private function unavailableText(bool $toRequester): string
    {
        $gone = $toRequester ? $this->offer->requestedBook : $this->offer->offeredBook;

        return $gone === null
            ? 'La solicitud de «'.$this->offer->requestedBook->title.'» se ha cancelado.'
            : '«'.$gone->title.'» ya no está disponible, así que la solicitud se ha cancelado.';
    }
}
