<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Neuf chiffres dont la clé de Luhn est valide. La saisie est déjà débarrassée
 * de ses espaces par la requête.
 */
class Siren implements ValidationRule
{
    public static function isValid(string $siren): bool
    {
        if (! preg_match('/^\d{9}$/', $siren)) {
            return false;
        }

        $sum = 0;

        foreach (str_split(strrev($siren)) as $index => $digit) {
            $value = (int) $digit * ($index % 2 === 0 ? 1 : 2);
            $sum += $value > 9 ? $value - 9 : $value;
        }

        return $sum % 10 === 0;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! self::isValid($value)) {
            $fail('Le SIREN doit contenir 9 chiffres et être valide.');
        }
    }
}
