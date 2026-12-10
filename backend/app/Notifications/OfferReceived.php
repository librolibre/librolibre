<?php

namespace App\Notifications;

use App\Models\Offer;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class OfferReceived extends Notification
{
    use Queueable;

    /**
     * Create a new notification instance.
     */
    public function __construct(
        private readonly Offer $offer,
    ) {}

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    // /**
    //  * Keeping in case we decide to add e-mail as a bonus
    //  */
    // public function toMail(object $notifiable): MailMessage
    // {
    //     return (new MailMessage)
    //         ->line('The introduction to the notification.')
    //         ->action('Notification Action', url('/'))
    //         ->line('Thank you for using our application!');
    // }

    /**
     * What the owner sees in the notification list; the link opens the offer.
     *
     * @return array{type: string, text: string, link: array{resource: string, id: int}}
     */
    public function toArray(object $notifiable): array
    {
        $requester = $this->offer->requester->username;
        $requestedBook = $this->offer->requestedBook->title;

        if ($this->offer->type === 'trade') {
            $offeredBook = $this->offer->offeredBook->title;
            $text = $requester.' quiere cambiarte «'.$requestedBook.'» por «'.$offeredBook.'».';
        } else {
            $text = $requester.' te pide que le regales «'.$requestedBook.'».';
        }

        return [
            'type' => 'offer_received',
            'text' => $text,
            'link' => ['resource' => 'offer', 'id' => $this->offer->id],
        ];
    }
}
