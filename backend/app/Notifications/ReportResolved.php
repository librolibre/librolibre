<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * To whoever made a report, when an admin resolves it (#77, RN-27). The same text whether it was valid or dismissed:
 * they aren't told what was decided.
 */
class ReportResolved extends Notification
{
    use Queueable;

    public function __construct(
        private readonly User $reported,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * What they see in the notification list; the link opens the reported user's profile.
     *
     * @return array{type: string, text: string, link: array{resource: string, id: int}}
     */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'report_resolved',
            'text' => 'Hemos revisado tu denuncia sobre '.$this->reported->username.' y ya está resuelta. Gracias por avisarnos.',
            'link' => ['resource' => 'profile', 'id' => $this->reported->id],
        ];
    }
}
