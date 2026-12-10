<?php

namespace App\Http\Resources;

use App\Models\Offer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An offer as one of its two sides sees it (Offer in the API contract): the "me"/"other" fields depend on the viewer.
 * Expects status, requester, and requestedBook/offeredBook with Book::withCardRelations() loaded.
 *
 * @mixin Offer
 */
class OfferResource extends JsonResource
{
    /** Statuses that can still expire (RN-10). */
    private const EXPIRING_STATUSES = ['pending', 'counteroffer'];

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $viewer = $request->user();
        $owner = $this->requestedBook->user;
        $iAmRequester = $viewer->id === $this->requester_id;

        $mine = $iAmRequester ? $this->requester_confirmed_at : $this->owner_confirmed_at;
        $other = $iAmRequester ? $this->owner_confirmed_at : $this->requester_confirmed_at;
        $lastRead = $iAmRequester ? $this->requester_last_read_at : $this->owner_last_read_at;

        // Mensajes que no he enviado yo (las tarjetas del sistema no tienen remitente) y posteriores a mi última lectura.
        // Una consulta por oferta: bien para una sola; el listado (GET /offers) tendrá que precargarlo - Laurence
        $unread = $this->messages()
            ->where(fn ($q) => $q->whereNull('user_sender_id')->orWhere('user_sender_id', '!=', $viewer->id))
            ->when($lastRead !== null, fn ($q) => $q->where('created_at', '>', $lastRead))
            ->count();

        return [
            'id' => $this->id,
            'type' => $this->type,
            'status' => $this->status->code,
            'requested_book' => new CatalogBookResource($this->requestedBook),
            'offered_book' => $this->offeredBook ? new CatalogBookResource($this->offeredBook) : null,
            'requester' => new UserSummaryResource($this->requester),
            'owner' => new UserSummaryResource($owner),
            'message' => $this->message,
            'counteroffer_made' => (bool) $this->counteroffer_made,
            // 'delivery_confirmed_by_me' => $this->requester_confirmed_at !== null,
            // 'delivery_confirmed_by_other' => $this->owner_confirmed_at !== null,
            // Desde el lado de quien mira: "me" es su columna, "other" la de la otra parte - Laurence
            'delivery_confirmed_by_me' => $mine !== null,
            'delivery_confirmed_by_other' => $other !== null,
            // Siempre false de momento: depende de RN-14 (cierre del chat) - Laurence
            'chat_read_only' => false,
            // 'unread_messages' => $this->messages()->where(fn ($q) => $q->whereNull('user_sender_id')->orWhere('user_sender_id', '!=', $viewer->id))->when(where('created_at', '>', $lastRead)),
            'unread_messages' => $unread,
            // Siempre false de momento: depende de RN-13 (valoraciones) - Laurence
            'can_rate' => false,
            // 'expires_at' => ($this->status === 'pending' || $this->status === 'counteroffer') ? $this->created_at->copy()->addDays(3) : null,
            // $this->status es el modelo OfferStatus: se compara su código - Laurence
            /** Fecha de caducidad si sigue pendiente o en contraoferta (RN-10). */
            'expires_at' => in_array($this->status->code, self::EXPIRING_STATUSES, true)
                ? $this->created_at->copy()->addDays(3)
                : null,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
