<?php

namespace App\Http\Resources;

use App\Models\Message;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A chat message (Message in the API contract): written by a person (type text, with sender and body) or a card the
 * server adds for an offer event (accepted, counteroffer...: no sender, sometimes a payload). Expects sender loaded.
 *
 * @mixin Message
 */
class MessageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'offer_id' => $this->offer_id,
            /** `text` o un evento de la solicitud (`offer_created`, `accepted`, `counteroffer`...). */
            'type' => $this->type,
            /** @var array<string, mixed>|null */
            'payload' => $this->payload,
            /** null en las tarjetas de eventos. */
            'sender' => $this->sender === null ? null : new UserSummaryResource($this->sender),
            'body' => $this->body,
            'created_at' => $this->created_at,
        ];
    }
}
