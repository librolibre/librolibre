<?php

namespace App\Http\Requests;

use App\Rules\Isbn;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Override;

class IsbnLookupRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        // auth:sanctum already guarantees a logged-in user, and any logged-in user can look up an ISBN
        return true;
    }

    /**
     * Cleans the ISBN before validating: removes hyphens and spaces and turns a final x into X.
     * The ISBN is a route parameter, not input, so it is read from the route and merged into the input
     * (rules() would be too late: validation has already collected the data by then).
     */
    #[Override]
    protected function prepareForValidation(): void
    {
        // $isbn = $this->route('isbn');
        // $clean = strtoupper(str_replace(['-', ' '], '', $isbn));
        // $this->merge(['isbn' => $clean]);
        // The same cleaning as POST /books: it lives in the Isbn rule
        $this->merge(['isbn' => Isbn::normalize((string) $this->route('isbn'))]);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'isbn' => ['required', 'string', new Isbn],
        ];
    }
}
