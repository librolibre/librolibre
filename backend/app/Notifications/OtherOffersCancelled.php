<?php

namespace App\Notifications;

use App\Models\Book;
use App\Models\Offer;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * To whoever had offered a book in several offers, when one of them is accepted (RN-07): a single notification for
 * all the others, which are cancelled. The link opens the accepted offer.
 */
class OtherOffersCancelled extends Notification
{
    use Queueable;

    public function __construct(
        private readonly Offer $accepted,
        private readonly Book $book,
        private readonly int $count,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array{type: string, text: string, link: array{resource: string, id: int}}
     */
    public function toArray(object $notifiable): array
    {
        $cancelled = $this->count === 1
            ? 'se ha cancelado tu otra oferta con este libro.'
            : 'se han cancelado tus otras '.$this->count.' ofertas con este libro.';

        return [
            'type' => 'offer_cancelled',
            'text' => '«'.$this->book->title.'» ya está reservado, así que '.$cancelled,
            'link' => ['resource' => 'offer', 'id' => $this->accepted->id],
        ];
    }
}
