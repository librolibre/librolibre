<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/**
 * A user as the admin panel sees it (AdminUser in the API contract).
 * Used by suspend/reactivate (#36) and by the admin user list and detail (#34).
 *
 * @mixin User
 */
class AdminUserDetailResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var FilesystemAdapter $photosDisk */
        $photosDisk = Storage::disk(config('filesystems.photos_disk'));

        $photoUrl = fn (?string $path): ?string => $path ? $photosDisk->url($path) : null;

        $averageRating = $this->ratingsReceived()->avg('score');

        return [
            /** @example 3 */
            'id' => $this->id,
            /** @example Ane */
            'username' => $this->username,
            /**
             * @var string|null
             *
             * @example https://example.com/storage/profile-photos/foto.jpg
             */
            'photo_url' => $photoUrl($this->photo_path),
            /** @example ane@example.com */
            'email' => $this->email,
            /**
             * Estado de la cuenta.
             *
             * @var 'active'|'suspended'|'deleted'
             */
            'status' => $this->status,
            /**
             * Corresponde a `profiles.code`.
             *
             * @var 'user'|'admin'
             */
            'role' => $this->profile->code,
            /** Fecha de alta. */
            'created_at' => $this->created_at,
            /** Libros publicados, en cualquier estado. */
            'books_count' => $this->books_count ?? $this->books()->count(),
            /** Media de las valoraciones recibidas (1 decimal), o `null` si no tiene ninguna. */
            'average_rating' => $averageRating === null ? null : round((float) $averageRating, 1),
            /** Avisos acumulados por denuncias (0 a 3). */
            'strikes' => $this->strikes,

            /** Libros del usuario. */

            /** Libros del usuario, en cualquier estado, del más reciente al más antiguo. */
            'books' => BookResource::collection($this->whenLoaded('books')),

            /** Sus solicitudes: las que ha hecho y las que ha recibido sobre sus libros, de la más reciente a la más antigua. */
            'offers' => OfferResource::collection($this->whenLoaded('exchanges')),

            /** Valoraciones recibidas por el usuario. */
            'ratings' => $this->whenLoaded('ratingsReceived', fn () => $this->ratingsReceived->map(fn ($rating) => [
                'id' => $rating->id,
                'offer_id' => $rating->offer_id,
                'rater' => $rating->rater ? [
                    'id' => $rating->rater->id,
                    'username' => $rating->rater->username,
                    'photo_url' => $photoUrl($rating->rater->photo_path),
                ] : null,
                'score' => $rating->score,
                'comment' => $rating->comment,
                'is_published' => (bool) ($rating->is_published ?? true),
                'created_at' => $rating->created_at,
            ])->values()),

            /** Acciones de administración sobre la cuenta, de la más reciente a la más antigua. */
            'actions' => $this->whenLoaded('actionsReceived', fn () => $this->actionsReceived->map(fn ($action) => [
                'action' => $action->action,
                'admin' => $action->admin ? [
                    'id' => $action->admin->id,
                    'username' => $action->admin->username,
                    'photo_url' => $photoUrl($action->admin->photo_path),
                ] : null,
                'reason' => $action->reason,
                'created_at' => $action->created_at,
            ])->values()),

            /** Denuncias contra el usuario (no las que ha hecho), de la más reciente a la más antigua. */
            'reports_received' => AdminReportResource::collection($this->whenLoaded('reportsReceived')),
        ];
    }
}
