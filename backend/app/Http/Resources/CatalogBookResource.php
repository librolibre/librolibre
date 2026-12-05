<?php

namespace App\Http\Resources;

use App\Models\Book;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * A book in the catalog (Book in the API contract): BookResource plus its relations, the owner and the distance.
 * Expects categories, defects, language, bindingType, condition, photos and user (with languages) loaded.
 *
 * @mixin Book
 */
class CatalogBookResource extends BookResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $viewer = $request->user();
        /** @var FilesystemAdapter $photosDisk */
        $photosDisk = Storage::disk(config('filesystems.photos_disk'));

        return [
            ...parent::toArray($request),
            'categories' => CategoryResource::collection($this->categories),
            // /** Código ISO 639-1. @example es */
            // 'language' => $this->language->code,
            // /** @var 'paperback'|'hardcover'|'pocket'|'other' */
            // 'binding_type' => $this->bindingType->code,
            // /** @var 'new'|'like_new'|'very_good'|'good'|'acceptable' */
            // 'condition' => $this->condition->code,
            // /**
            //  * Códigos de los defectos.
            //  * @var list<string>
            //  */
            // 'defects' => $this->defects->pluck('code'),
            // Código y nombre en español, como las categorías: el front muestra el nombre de la base de datos - Laurence
            /** Idioma del libro: código ISO 639-1 y nombre. */
            'language' => new LanguageResource($this->language),
            /** Formato: código (`paperback`, `hardcover`, `pocket`, `other`) y nombre. */
            'binding_type' => new LookupResource($this->bindingType),
            /** Estado de conservación: código (`new` … `acceptable`) y nombre. */
            'condition' => new LookupResource($this->condition),
            /** Defectos: código y nombre de cada uno. */
            'defects' => LookupResource::collection($this->defects),
            /** @var list<array{id: int, url: string}> */
            'photos' => $this->photos->map(fn ($photo) => [
                'id' => $photo->id,
                'url' => $photosDisk->url($photo->path),
            ]),
            /**
             * En km. Solo con sesión iniciada (RF-02); `null` si alguno de los dos no tiene ubicación.
             * @var float|null
             */
            'distance_km' => $this->when(
                $viewer !== null,
                fn () => $this->distance_km === null ? null : round((float) $this->distance_km, 1),
            ),
            'owner' => new PublicUserResource($this->user),
            'is_mine' => $viewer !== null && $this->user_id === $viewer->id,
        ];
    }
}
