<?php

namespace App\Http\Requests;

use App\Models\User;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * First login: the user accepts the privacy policy and chooses their username, which can't be changed later.
 * If they had already accepted, nothing is asked and the username sent is ignored.
 */
class PrivacyConsentRequest extends FormRequest
{
    public const USERNAME_TAKEN = 'Ese nombre de usuario ya está cogido.';

    /** "usuario-…" is used by the app (AuthController, AccountService); the others could pass for the team. */
    private const RESERVED = '/^(usuario-.*|admin|administrador|moderador|soporte|librolibre)$/iu';

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        if ($this->user()?->privacy_accepted_at !== null) {
            return [];
        }

        return [
            /** Público y permanente. Letras, números, puntos, guiones y guiones bajos; no distingue mayúsculas. */
            'username' => [
                'bail', 'required', 'string', 'min:3', 'max:20',
                'regex:/^[\p{Latin}0-9._-]+$/u',
                'not_regex:'.self::RESERVED,
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (User::whereRaw('lower(username) = lower(?)', [$value])->whereKeyNot($this->user()?->id)->exists()) {
                        $fail(self::USERNAME_TAKEN);
                    }
                },
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'username.required' => 'Elige un nombre de usuario.',
            'username.min' => 'El nombre de usuario debe tener al menos 3 caracteres.',
            'username.max' => 'El nombre de usuario no puede tener más de 20 caracteres.',
            'username.regex' => 'Usa solo letras, números, puntos, guiones y guiones bajos, sin espacios.',
            'username.not_regex' => 'Ese nombre de usuario está reservado. Elige otro.',
        ];
    }
}
