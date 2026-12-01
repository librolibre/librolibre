<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

class Isbn implements ValidationRule
{
    /**
     * Run the validation rule.
     *
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        // JSON can send a number or null: only strings can be an ISBN
        if (! is_string($value)) {
            $fail('El ISBN no es válido.');

            return;
        }

        // First check - ISBN 10 or 13? Anything else is invalid
        if (preg_match('/^\d{9}[\dX]\z/', $value)) {
            $valid = $this->isValidIsbn10($value);
        } elseif (preg_match('/^\d{13}\z/', $value)) {
            $valid = $this->isValidIsbn13($value);
        } else {
            $valid = false;
        }

        if (! $valid) {
            $fail('El ISBN no es válido.');
        }
    }

    /** Weights 10, 9, … 1; X counts as 10. Valid when the sum is divisible by 11. */
    private function isValidIsbn10(string $isbn): bool
    {
        $sum = 0;

        foreach (str_split($isbn) as $i => $char) {
            $value = $char === 'X' ? 10 : (int) $char;
            $sum += $value * (10 - $i);
        }

        return $sum % 11 === 0;
    }

    /** Weights 1, 3, 1, 3, …. Valid when the sum is divisible by 10. */
    private function isValidIsbn13(string $isbn): bool
    {
        $sum = 0;

        foreach (str_split($isbn) as $i => $char) {
            $value = (int) $char;
            $weight = $i % 2 === 0 ? 1 : 3;
            $sum += $value * $weight;
        }

        return $sum % 10 === 0;
    }
}
