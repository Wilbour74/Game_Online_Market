<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Format IBAN : pays, clé, longueur du pays quand elle est connue, puis
 * contrôle modulo 97. La saisie est déjà normalisée (sans espaces, en majuscules).
 */
class Iban implements ValidationRule
{
    private const LENGTHS = [
        'FR' => 27, 'DE' => 22, 'BE' => 16, 'ES' => 24, 'IT' => 27,
        'LU' => 20, 'NL' => 18, 'CH' => 21, 'GB' => 22, 'PT' => 25,
    ];

    public static function normalize(string $iban): string
    {
        return strtoupper((string) preg_replace('/\s+/', '', $iban));
    }

    public static function isValid(string $iban): bool
    {
        if (! preg_match('/^[A-Z]{2}\d{2}[A-Z0-9]{11,30}$/', $iban)) {
            return false;
        }

        $expected = self::LENGTHS[substr($iban, 0, 2)] ?? null;

        if ($expected !== null && strlen($iban) !== $expected) {
            return false;
        }

        $rearranged = substr($iban, 4).substr($iban, 0, 4);
        $digits = '';

        foreach (str_split($rearranged) as $char) {
            $digits .= ctype_alpha($char) ? (string) (ord($char) - 55) : $char;
        }

        $remainder = 0;

        foreach (str_split($digits, 7) as $chunk) {
            $remainder = (int) ($remainder.$chunk) % 97;
        }

        return $remainder === 1;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! self::isValid($value)) {
            $fail('Cet IBAN n\'est pas valide : vérifie le pays, la clé et la longueur.');
        }
    }
}
