<?php

namespace App\Http\Requests\Seller;

use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Règles communes à l'ajout et à la modification d'une clé.
 */
trait GameKeyPriceRules
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    protected function priceRules(): array
    {
        return [
            'price' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:99999999.99'],
            'promotion' => ['nullable', 'integer', 'between:1,100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function priceMessages(): array
    {
        return [
            'price.required' => 'Le prix est obligatoire.',
            'price.numeric' => 'Le prix doit être un nombre.',
            'price.decimal' => 'Le prix doit avoir au plus deux décimales.',
            'price.min' => 'Le prix doit être d\'au moins 0,01 €.',
            'price.max' => 'Le prix est trop élevé.',
            'promotion.integer' => 'La promotion doit être un nombre entier.',
            'promotion.between' => 'La promotion doit être comprise entre 1 et 100.',
        ];
    }
}
