<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreOfferRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            /** Trueque o donación. */
            'type' => ['required', 'in:trade,donation'],
            /** Libro que se pide. */
            'requested_book_id' => ['bail', 'required', 'integer', Rule::exists('books', 'id')],
            /** Obligatorio si `type` es `trade`; vacío si es `donation`. */
            'offered_book_id' => ['bail', 'nullable', 'integer', 'required_if:type,trade',
                'prohibited_if:type,donation', Rule::exists('books', 'id')->where('user_id', $this->user()->id)],
            /** Mensaje opcional para el propietario. */
            'message' => ['nullable', 'string', 'max:500'],
        ];
    }
}
