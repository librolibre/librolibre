<?php

namespace App\Http\Requests;

use App\Http\Controllers\Api\CatalogController;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

/**
 * The filters of GET /catalog and GET /catalog/map: the same ones, so the list and the map show the same books.
 */
class CatalogFilterRequest extends FormRequest
{
    /** category=novel is the same as category[]=novel. */
    protected function prepareForValidation(): void
    {
        $this->merge(array_map(Arr::wrap(...), $this->only(['category', 'language', 'binding_type'])));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            /** Título, autor o ISBN. */
            'q' => ['sometimes', 'string', 'max:255'],
            /** Uno o varios códigos (los de `GET /categories`): libros de cualquiera de esas categorías. */
            'category' => ['sometimes', 'array'],
            'category.*' => ['string', Rule::exists('categories', 'code')],
            /** Uno o varios códigos ISO 639-1 (los de `GET /languages`): libros en cualquiera de esos idiomas. */
            'language' => ['sometimes', 'array'],
            'language.*' => ['string', Rule::exists('languages', 'code')],
            /** Estado mínimo; devuelve ese estado o mejores. */
            'min_condition' => ['sometimes', Rule::in(CatalogController::CONDITIONS_BEST_FIRST)],
            /** Excluye los libros con los defectos especificados(e.g., «sin subrayados»). */
            'exclude_defects' => ['sometimes', 'array'],
            'exclude_defects.*' => ['in:underlining,margin_notes,doodles,name_or_dedication,damaged_cover,damaged_spine,folded_pages,loose_pages,water_damage,yellowed_pages,odor,child_use,missing_material,library_stamp'],
            /** Uno o varios formatos: libros en cualquiera de ellos. */
            'binding_type' => ['sometimes', 'array'],
            'binding_type.*' => ['in:paperback,hardcover,pocket,other'],
            /** `true`: solo libros que se pueden pedir en donación. */
            'is_donation' => ['sometimes', 'boolean'],
            'year_min' => ['sometimes', 'integer'],
            'year_max' => ['sometimes', 'integer'],
            /** `1`: solo libros con algún defecto; `0`: solo libros sin defectos. Sin el parámetro no se filtra. */
            'has_defects' => ['sometimes', 'boolean'],
            /** En km. Sin ubicación en el perfil se ignora. */
            'max_distance' => ['sometimes', 'numeric', 'gt:0'],
            /** Por defecto `newest`. Sin ubicación en el perfil, `distance` ordena por `newest`. */
            'sort' => ['sometimes', 'in:distance,newest,title'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ];
    }
}
