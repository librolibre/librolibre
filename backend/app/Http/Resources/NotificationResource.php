<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Notifications\DatabaseNotification;

/**
 * A notification (Notification in the API contract). Its type, text and link come from each class's toArray()
 * in app/Notifications, saved as they were when it was sent.
 *
 * @mixin DatabaseNotification
 */
class NotificationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            /** `offer_received`, `offer_accepted`, `message_received`... */
            'type' => $this->data['type'],
            'text' => $this->data['text'],
            /**
             * A dónde lleva al pulsarla: `resource` es `offer`, `chat`, `book` o `profile`.
             *
             * @var array{resource: string, id: int|null}
             */
            'link' => $this->data['link'],
            'read_at' => $this->read_at,
            'created_at' => $this->created_at,
        ];
    }
}
