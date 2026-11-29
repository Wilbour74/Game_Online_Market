<?php

namespace App\Rules;

use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

/**
 * Règles d'identité communes à l'inscription et au profil.
 */
final class AccountRules
{
    /**
     * Prénom + espace + nom doivent tenir dans `users.name` (255 caractères).
     */
    private const NAME_PART_MAX_LENGTH = 127;

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public static function identity(?User $ignoredUser = null): array
    {
        return [
            'firstname' => ['required', 'string', 'max:'.self::NAME_PART_MAX_LENGTH],
            'lastname' => ['required', 'string', 'max:'.self::NAME_PART_MAX_LENGTH],
            'email' => [
                'bail',
                'required',
                'string',
                'lowercase',
                'email',
                'max:255',
                new NotReservedEmail,
                Rule::unique(User::class)->ignore($ignoredUser?->id),
            ],
        ];
    }
}
