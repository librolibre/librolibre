<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * To the reported user, when an admin confirms a report about them (#77, RF-40). It gives the admin's reason and the
 * strikes they have, and never who reported them (RN-23). It also doesn't say when no strike was added (RN-25):
 * that would tell them it was someone who had already reported them.
 */
class StrikeReceived extends Notification
{
    use Queueable;

    public function __construct(
        private readonly string $reason,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * What they see in the notification list; the link opens their own profile.
     *
     * @return array{type: string, text: string, link: array{resource: string, id: int}}
     */
    public function toArray(User $notifiable): array
    {
        return [
            'type' => 'strike_received',
            'text' => 'Hemos revisado una denuncia sobre tu cuenta y la hemos dado por válida. Motivo: '.$this->reason
                .' Strikes: '.$notifiable->strikes.' de '.User::MAX_STRIKES.'.',
            'link' => ['resource' => 'profile', 'id' => $notifiable->id],
        ];
    }
}
