<?php

namespace App\Http\Requests;

/**
 * GET /catalog/autocomplete: the catalogue's filters, but here the text is the point, so it is required.
 */
class AutocompleteRequest extends CatalogFilterRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            /** Lo que se va escribiendo: parte del título o del autor, o el ISBN. */
            'q' => ['required', 'string', 'max:255'],
        ];
    }
}
