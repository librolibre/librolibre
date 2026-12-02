<?php

namespace App\Http\Requests;

use App\Rules\Isbn;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Override;

/**
 * POST /books (#39): the book's data (BookInput in docs/api/openapi.yaml).
 * Categories, language, binding type, condition and defects arrive as codes and are checked against their
 * lookup tables (Rule::exists), so an unknown code is a 422 and never a foreign-key 500.
 */
class StoreBookRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        // auth:sanctum already guarantees a logged-in user, and any logged-in user can publish a book
        return true;
    }

    /**
     * Cleans the ISBN before validating, like GET /isbn/{isbn}: the column is 13 characters and the
     * catalogue searches by it. It is optional (RF-08), so only a non-empty string is cleaned.
     */
    #[Override]
    protected function prepareForValidation(): void
    {
        $isbn = $this->input('isbn');

        if (is_string($isbn) && $isbn !== '') {
            $this->merge(['isbn' => Isbn::normalize($isbn)]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            /** Vacío si se añade a mano (RF-08). Se aceptan guiones y espacios. */
            'isbn' => ['nullable', 'string', new Isbn],
            'title' => ['required', 'string', 'max:255'],
            'author' => ['required', 'string', 'max:255'],
            'publisher' => ['nullable', 'string', 'max:255'],
            'publication_year' => ['nullable', 'integer'],
            'publication_place' => ['nullable', 'string', 'max:255'],
            'edition_name' => ['nullable', 'string', 'max:255'],
            'page_count' => ['nullable', 'integer', 'min:1'],
            'dimensions' => ['nullable', 'string', 'max:50'],
            /** En gramos (hasta 2 decimales). */
            'weight' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:9999.99'],
            'cover_url' => ['nullable', 'string', 'url', 'max:255'],
            /** Códigos de las categorías (los de `GET /categories`). */
            'categories' => ['required', 'array', 'min:1'],
            'categories.*' => ['string', 'distinct', Rule::exists('categories', 'code')],
            /** Código ISO 639-1 (los de `GET /languages`). */
            'language' => ['required', 'string', Rule::exists('languages', 'code')],
            'binding_type' => ['required', 'string', Rule::exists('binding_types', 'code')],
            'condition' => ['required', 'string', Rule::exists('book_conditions', 'code')],
            'defects' => ['sometimes', 'array'],
            'defects.*' => ['string', 'distinct', Rule::exists('defects', 'code')],
            /** `false` = «Solo trueque»; `true` = «Trueque y donación» (RN-04). */
            'is_donation' => ['required', 'boolean'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }
}
