<?php

namespace App\Events;

use App\Http\Resources\NotificationResource;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Queue\SerializesModels;

/**
 * A new notification, live (#67): through Reverb, on its owner's private channel user.{id}.
 * Now, not queued, like MessageSent: there may be no queue worker. BroadcastNotification sends it.
 */
class NotificationReceived implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public readonly DatabaseNotification $notification,
    ) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel('user.'.$this->notification->getAttribute('notifiable_id'));
    }

    public function broadcastAs(): string
    {
        return 'NotificationReceived';
    }

    /**
     * The same JSON as each item of GET /notifications.
     *
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return (new NotificationResource($this->notification))->resolve(new Request);
    }
}
