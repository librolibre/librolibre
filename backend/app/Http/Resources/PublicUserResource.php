<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/**
 * Another user's public profile (PublicUser in the API contract).
 * Never includes email, postal code or coordinates: those are only in OwnUserResource.
 *
 * @mixin User
 */
class PublicUserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        // Lists (the catalog) preload these columns in the same query (withAvg, withCount, withExchangesCount);
        // a single profile has none of them and runs the queries here.
        // $averageRating = $this->preloaded('ratings_received_avg_score', fn () => $this->ratingsReceived()->avg('score'));
        // Solo las valoraciones publicadas (RN-13) - Laurence
        $averageRating = $this->preloaded(
            'published_ratings_received_avg_score',
            fn () => $this->publishedRatingsReceived()->avg('score'),
        );
        // The logged-in user looking at this profile, or null for a visitor (auth.optional)
        $viewer = $request->user();
        // The photos disk comes from config (public locally, a bucket in production)
        /** @var FilesystemAdapter $photosDisk */
        $photosDisk = Storage::disk(config('filesystems.photos_disk'));

        // The comments on each key become the field descriptions in Scramble (in Spanish, like the contract)
        return [
            'id' => $this->id,
            'username' => $this->username,
            /** @var string|null */
            // 'photo_url' => $this->photo_path ? Storage::disk('public')->url($this->photo_path) : null,
            'photo_url' => $this->photo_path ? $photosDisk->url($this->photo_path) : null,
            'description' => $this->description,
            /**
             * Códigos de los idiomas de lectura.
             * @var list<string>
             * @example ["es", "eu"]
             */
            'languages' => $this->languages->pluck('code'),
            'average_rating' => $averageRating === null ? null : round((float) $averageRating, 1),
            // 'ratings_count' => (int) $this->preloaded('ratings_received_count', fn () => $this->ratingsReceived()->count()),
            /** Solo las valoraciones publicadas (RN-13). */
            'ratings_count' => (int) $this->preloaded(
                'published_ratings_received_count',
                fn () => $this->publishedRatingsReceived()->count(),
            ),
            /** Intercambios completados, como solicitante o como dueño del libro. */
            'exchanges_count' => (int) $this->preloaded('exchanges_count', fn () => $this->completedExchangesCount()),
            'member_since' => $this->created_at,
            /**
             * Solo si hay sesión iniciada: `true` si yo he bloqueado a este usuario.
             * @var bool
             */
            // when(): for a visitor the key is left out of the JSON; the query only runs for a logged-in user
            'blocked_by_me' => $this->when(
                $viewer !== null,
                fn () => (bool) $this->preloaded('blocked_by_me', fn () => $viewer->blockedUsers()->whereKey($this->id)->exists()),
            ),
        ];
    }

    /**
     * The column if the query already selected it (even when it is null), or else the result of $query.
     */
    private function preloaded(string $column, callable $query): mixed
    {
        return array_key_exists($column, $this->resource->getAttributes())
            ? $this->resource->getAttribute($column)
            : $query();
    }
}
