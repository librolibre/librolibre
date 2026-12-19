<?php

namespace App\Http\Requests;

use App\Http\Controllers\Api\CatalogController;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The filters of GET /catalog and GET /catalog/map: the same ones, so the list and the map show the same books.
 */
class CatalogFilterRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            /** Título, autor o ISBN. */
            'q' => ['sometimes', 'string', 'max:255'],
            /** Código de la categoría (los de `GET /categories`). */
            'category' => ['sometimes', 'string', Rule::exists('categories', 'code')],
            /** Código ISO 639-1 (los de `GET /languages`). */
            'language' => ['sometimes', 'string', Rule::exists('languages', 'code')],
            /** Estado mínimo; devuelve ese estado o mejores. */
            'min_condition' => ['sometimes', Rule::in(CatalogController::CONDITIONS_BEST_FIRST)],
            /** Excluye los libros con los defectos especificados(e.g., «sin subrayados»). */
            'exclude_defects' => ['sometimes', 'array'],
            'exclude_defects.*' => ['in:underlining,margin_notes,doodles,name_or_dedication,damaged_cover,damaged_spine,folded_pages,loose_pages,water_damage,yellowed_pages,odor,child_use,missing_material,library_stamp'],
            'binding_type' => ['sometimes', 'in:paperback,hardcover,pocket,other'],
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
