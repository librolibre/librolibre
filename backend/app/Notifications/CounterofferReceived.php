<?php

namespace App\Notifications;

use App\Models\Offer;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * To the requester, when the owner asks for another of their books instead of the one they offered (#57, RN-09).
 */
class CounterofferReceived extends Notification
{
    use Queueable;

    /**
     * @param  string  $previousBook  title of the book the requester had offered
     */
    public function __construct(
        private readonly Offer $offer,
        private readonly string $previousBook,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * What the requester sees in the notification list; the link opens the offer.
     *
     * @return array{type: string, text: string, link: array{resource: string, id: int}}
     */
    public function toArray(object $notifiable): array
    {
        $owner = $this->offer->requestedBook->user->username;

        return [
            'type' => 'counteroffer_received',
            'text' => $owner.' te propone «'.$this->offer->offeredBook?->title.'» en lugar de «'.$this->previousBook
                .'» a cambio de «'.$this->offer->requestedBook->title.'».',
            'link' => ['resource' => 'offer', 'id' => $this->offer->id],
        ];
    }
}
