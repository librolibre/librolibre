<?php

namespace App\Http\Resources;

use App\Models\Book;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/**
 * A book on the map (MapMarker in the API contract): just enough to draw it; the rest is in GET /books/{book}.
 * It is the only place where a user's location goes out to others (the book leads to its owner), so it must never be
 * more precise than the rounded one we store, about 1 km. Expects photos loaded and the owner's coordinates selected (CatalogController::map).
 *
 * @mixin Book
 */
class MapMarkerResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var FilesystemAdapter $photosDisk */
        $photosDisk = Storage::disk(config('filesystems.photos_disk'));
        $photo = $this->photos->first();

        return [
            'book_id' => $this->id,
            'title' => $this->title,
            /** La portada de Open Library o, si no hay, la primera foto del libro. */
            'cover_url' => $this->cover_url ?? ($photo === null ? null : $photosDisk->url($photo->path)),
            /** `available`, `locked` (ofrecido en otro trueque, pero se puede pedir) o `reserved`. */
            'status' => $this->status,
            /**
             * Aproximada: la del propietario, redondeada a 2 decimales (≈ 1 km).
             *
             * @var array{latitude: float, longitude: float}
             */
            'location' => [
                'latitude' => round((float) $this->getAttribute('owner_latitude'), 2),
                'longitude' => round((float) $this->getAttribute('owner_longitude'), 2),
            ],
        ];
    }
}
