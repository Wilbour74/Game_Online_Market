<?php

namespace App\Http\Requests\Seller;

use App\Models\GamesKeys;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreGameKeyRequest extends FormRequest
{
    use GameKeyOfferRules;

    public const DUPLICATE_MESSAGE = 'Cette clé est déjà présente sur la plateforme.';

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'game_id' => ['required', 'integer', 'exists:games,id'],
            'code' => [
                'bail',
                'required',
                'string',
                'max:64',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (GamesKeys::normalizeCode($value) === '') {
                        $fail('Le code de la clé ne contient aucun caractère utile.');
                    } elseif (GamesKeys::codeExists($value)) {
                        $fail(self::DUPLICATE_MESSAGE);
                    }
                },
            ],
            ...$this->offerRules(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'game_id.required' => 'Choisissez un jeu du catalogue.',
            'game_id.integer' => 'Choisissez un jeu du catalogue.',
            'game_id.exists' => 'Ce jeu n\'existe pas dans le catalogue.',
            'code.required' => 'Le code de la clé est obligatoire.',
            'code.string' => 'Le code de la clé doit être un texte.',
            'code.max' => 'Le code de la clé ne doit pas dépasser 64 caractères.',
            ...$this->offerMessages(),
        ];
    }
}
