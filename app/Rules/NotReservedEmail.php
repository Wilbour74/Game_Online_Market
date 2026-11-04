<?php

namespace App\Rules;

use App\Models\User;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Le domaine des comptes anonymisés n'appartient qu'à la plateforme.
 */
class NotReservedEmail implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $domain = mb_strtolower(trim((string) strrchr((string) $value, '@'), '@ '));
        $reserved = User::ANONYMIZED_EMAIL_DOMAIN;

        if ($domain === $reserved || str_ends_with($domain, ".{$reserved}")) {
            $fail('Cette adresse e-mail ne peut pas être utilisée.');
        }
    }
}
