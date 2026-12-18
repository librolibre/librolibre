<?php

namespace App\Events;

use App\Http\Resources\MessageResource;
use App\Models\Message;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Http\Request;
use Illuminate\Queue\SerializesModels;

/**
 * A new message in the chat of an offer (#69): one written by a party or an offer event's card.
 * Sent through Reverb on the private channel offer.{id}, to both parties; the sender gets it too, and the front end
 * skips the ids it already has. Now, not queued: there may be no queue worker, and a chat has to be instant.
 * Message::booted() sends it after the commit, and a Reverb that is down never breaks the request.
 */
class MessageSent implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public readonly Message $message,
    ) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel('offer.'.$this->message->offer_id);
    }

    public function broadcastAs(): string
    {
        return 'MessageSent';
    }

    /**
     * The same JSON as each item of GET /offers/{offer}/messages.
     *
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        $this->message->loadMissing('sender');

        return (new MessageResource($this->message))->resolve(new Request);
    }
}
