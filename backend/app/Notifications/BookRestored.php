<?php

namespace App\Notifications;

use App\Models\Book;
use Illuminate\Notifications\Notification;

/**
 * An admin restored one of my hidden books (#53): it is available again.
 * Same shape as BookHidden (type, text and link), in Laravel's notifications table.
 */
class BookRestored extends Notification
{
    public function __construct(
        private readonly Book $book,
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
            'type' => 'book_restored',
            'text' => "Un administrador ha restaurado tu libro «{$this->book->title}». Vuelve a estar disponible.",
            'link' => ['resource' => 'book', 'id' => $this->book->id],
        ];
    }
}
