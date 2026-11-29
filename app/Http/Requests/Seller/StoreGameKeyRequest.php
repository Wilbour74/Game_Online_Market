<?php

namespace App\Http\Requests\Seller;

use App\Models\GamesKeys;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class StoreGameKeyRequest extends FormRequest
{
    use GameKeyOfferRules;

    public const DUPLICATE_MESSAGE = 'Cette clé est déjà présente sur la plateforme.';

    public const INCOMPLETE_PROFILE_MESSAGE = 'Complète ton profil vendeur avant d\'ajouter une clé.';

    /**
     * Un vendeur approuvé avant l'inscription vérifiée garde son rôle, mais ne
     * peut plus ajouter de clé tant que son profil n'est pas complet.
     */
    public function authorize(): bool
    {
        // Un admin ne vend pas : il n'a pas de dossier vendeur (DSA) à présenter.
        return ! $this->user()->isAdmin() && ! $this->user()->needsSellerProfile();
    }

    protected function failedAuthorization(): void
    {
        abort_if($this->user()->isAdmin(), 403, 'Un administrateur ne peut pas vendre de clé.');

        throw new HttpResponseException(
            redirect()->route('profile.seller-request.create')->with('error', self::INCOMPLETE_PROFILE_MESSAGE),
        );
    }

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
            'game_id.required' => 'Choisis un jeu du catalogue.',
            'game_id.integer' => 'Choisis un jeu du catalogue.',
            'game_id.exists' => 'Ce jeu n\'existe pas dans le catalogue.',
            'code.required' => 'Le code de la clé est obligatoire.',
            'code.string' => 'Le code de la clé doit être un texte.',
            'code.max' => 'Le code de la clé ne doit pas dépasser 64 caractères.',
            ...$this->offerMessages(),
        ];
    }
}
