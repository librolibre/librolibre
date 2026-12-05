<?php

namespace App\Notifications;

use App\Models\Book;
use Illuminate\Notifications\Notification;

/**
 * An admin hid one of my books (#53, RN-18). Saved in Laravel's notifications table (the database channel);
 * the notification centre (#67) reads it. data has the shape of Notification in the contract: type, text and link.
 */
class BookHidden extends Notification
{
    public function __construct(
        private readonly Book $book,
        private readonly string $reason,
    ) {}

    /**
     * @return list<string>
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
        return [
            'type' => 'book_hidden',
            'text' => "Un administrador ha ocultado tu libro «{$this->book->title}». Motivo: {$this->reason}",
            'link' => ['resource' => 'book', 'id' => $this->book->id],
        ];
    }
}
