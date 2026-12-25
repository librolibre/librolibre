<?php

namespace App\Http\Resources;

use App\Models\Book;
use App\Models\Offer;
use App\Models\User;
use App\Services\ChatService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Gate;

/**
 * An offer as one of its two sides sees it (Offer in the API contract): the "me"/"other" fields depend on the viewer,
 * and are null for an admin who only looks. People and books the viewer can no longer see are masked (#65).
 * Expects Offer::resourceRelations() loaded.
 *
 * @mixin Offer
 */
class OfferResource extends JsonResource
{
    // /** Statuses that can still expire (RN-10). */
    // private const EXPIRING_STATUSES = ['pending', 'counteroffer'];

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $viewer = $request->user();
        $owner = $this->requestedBook->user;
        $iAmRequester = $this->isRequester($viewer);
        $isParty = $this->isParty($viewer);

        $mine = $iAmRequester ? $this->requester_confirmed_at : $this->owner_confirmed_at;
        $other = $iAmRequester ? $this->owner_confirmed_at : $this->requester_confirmed_at;
        $lastRead = $iAmRequester ? $this->requester_last_read_at : $this->owner_last_read_at;

        // El listado lo precarga (Offer::withUnreadCount); una sola oferta (store) hace la consulta aquí - Laurence
        $unread = $isParty ? (int) $this->preloaded(
            'unread_messages',
            fn () => $this->messages()
                ->where(fn ($q) => $q->whereNull('user_sender_id')->orWhere('user_sender_id', '!=', $viewer->id))
                ->when($lastRead !== null, fn ($q) => $q->where('created_at', '>', $lastRead))
                ->count(),
        ) : null;

        return [
            'id' => $this->id,
            'type' => $this->type,
            'status' => $this->status->code,
            'requested_book' => $this->bookFor($this->requestedBook, $viewer),
            'offered_book' => $this->offeredBook ? $this->bookFor($this->offeredBook, $viewer) : null,
            'requester' => $this->personFor($this->requester, $viewer),
            'owner' => $this->personFor($owner, $viewer),
            'message' => $this->message,
            'counteroffer_made' => (bool) $this->counteroffer_made,
            'delivery_confirmed_by_me' => $isParty ? $mine !== null : null,
            'delivery_confirmed_by_other' => $isParty ? $other !== null : null,
            // 'chat_read_only' => false,
            // Con la misma regla que el chat (RN-14), para que el front desactive el campo de escribir - Laurence
            'chat_read_only' => in_array($this->status->code, ChatService::READ_ONLY_STATUSES, true),
            'unread_messages' => $unread,
            /**
             * En las tarjetas de eventos, `body` es null. null si no hay mensajes o para un administrador que no es parte.
             *
             * @var array{type: string, body: string|null, payload: array<string, mixed>|null, sent_by_me: bool, created_at: string}|null
             */
            'last_message' => $isParty ? $this->lastMessageFor($viewer) : null,
            // 'can_rate' => false,
            // Solo en un intercambio completado y si aún no lo he valorado (RN-12) - Laurence
            'can_rate' => $isParty && $this->status->code === 'completed' && ! $this->preloaded(
                'rated_by_me',
                fn () => $this->ratings()->where('user_rater_id', $viewer->id)->exists(),
            ),
            /** Fecha de caducidad si sigue pendiente o en contraoferta (RN-10). */
            // 'expires_at' => in_array($this->status->code, self::EXPIRING_STATUSES, true)
            //     ? $this->created_at->copy()->addDays(3)
            //     : null,
            // La contraoferta reinicia el plazo, así que ahora la fecha se guarda - Laurence
            'expires_at' => in_array($this->status->code, Offer::OPEN_STATUSES, true) ? $this->expires_at : null,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }

    /**
     * No sender, only sent_by_me: the other party may have to stay «Usuario desconocido».
     *
     * @return array<string, mixed>|null
     */
    private function lastMessageFor(User $viewer): ?array
    {
        $message = $this->lastMessage;

        return $message === null ? null : [
            'type' => $message->type,
            'body' => $message->body,
            'payload' => $message->payload,
            'sent_by_me' => $message->user_sender_id === $viewer->id,
            'created_at' => $message->created_at,
        ];
    }

    /**
     * The book's card, or only its title and author when the viewer can no longer see it (BookPolicy::view:
     * hidden, withdrawn, its owner suspended or deleted, or the owner blocked them). Admins always see it whole.
     *
     * @return CatalogBookResource|array{id: null, title: string, author: string|null}
     */
    private function bookFor(Book $book, User $viewer): CatalogBookResource|array
    {
        if (Gate::forUser($viewer)->allows('view', $book) || $viewer->isAdmin()) {
            return new CatalogBookResource($book);
        }

        return ['id' => null, 'title' => $book->title, 'author' => $book->author];
    }

    /**
     * The person, or «Usuario desconocido» when the viewer can't see their profile (UserPolicy::view:
     * they blocked the viewer, or deleted their account). Admins always see who it is.
     *
     * @return UserSummaryResource|array{id: null, username: string, photo_url: null}
     */
    private function personFor(User $user, User $viewer): UserSummaryResource|array
    {
        if (Gate::forUser($viewer)->allows('view', $user) || $viewer->isAdmin()) {
            return new UserSummaryResource($user);
        }

        return ['id' => null, 'username' => 'Usuario desconocido', 'photo_url' => null];
    }

    /**
     * The column if the query already selected it (even when it is null), or else the result of $query.
     * Same helper as PublicUserResource.
     */
    private function preloaded(string $column, callable $query): mixed
    {
        return array_key_exists($column, $this->resource->getAttributes())
            ? $this->resource->getAttribute($column)
            : $query();
    }
}
