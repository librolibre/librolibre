<?php

namespace App\Notifications;

use App\Models\Offer;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * To the other party, when someone writes in the chat of an offer (#69). Only one while it is unread:
 * ChatService doesn't send another for the same chat until this one is read, so a conversation doesn't
 * fill the list. Reading the chat (POST messages/read) marks it as read.
 */
class MessageReceived extends Notification
{
    use Queueable;

    public function __construct(
        private readonly Offer $offer,
        private readonly User $sender,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * What they see in the notification list; the link opens the chat.
     *
     * @return array{type: string, text: string, link: array{resource: string, id: int}}
     */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'message_received',
            'text' => $this->sender->username.' te ha escrito sobre «'.$this->offer->requestedBook->title.'».',
            'link' => ['resource' => 'chat', 'id' => $this->offer->id],
        ];
    }
}
