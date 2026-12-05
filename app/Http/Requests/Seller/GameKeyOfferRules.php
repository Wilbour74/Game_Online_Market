<?php

namespace App\Http\Requests\Seller;

use App\Enums\Launcher;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Règles communes à l'ajout et à la modification d'une clé : ce que le vendeur
 * peut changer tant que la clé est disponible.
 */
trait GameKeyOfferRules
{
    /** Montant minimum que Stripe accepte d'encaisser, en euros. */
    private const MINIMUM_PAID_PRICE = 0.50;

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    protected function offerRules(): array
    {
        return [
            'launcher' => ['required', Rule::enum(Launcher::class)],
            'price' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:99999999.99'],
            'promotion' => ['nullable', 'integer', 'between:1,90'],
        ];
    }

    /**
     * Le prix payé après promotion ne peut pas descendre sous le minimum Stripe.
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->hasAny(['price', 'promotion'])) {
                return;
            }

            $price = (float) $this->input('price');
            $paid = round($price * (100 - (int) $this->input('promotion', 0)) / 100, 2);

            if ($paid < self::MINIMUM_PAID_PRICE) {
                $validator->errors()->add('price', "Le prix payé par l'acheteur, promotion comprise, doit être d'au moins 0,50 € : augmente ton prix ou réduis ta promotion.");
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    protected function offerMessages(): array
    {
        return [
            'launcher.required' => 'Choisis le launcher sur lequel la clé s\'active.',
            'launcher.enum' => 'Ce launcher n\'est pas proposé sur ggdeals.',
            'price.required' => 'Le prix est obligatoire.',
            'price.numeric' => 'Le prix doit être un nombre.',
            'price.decimal' => 'Le prix doit avoir au plus deux décimales.',
            'price.min' => 'Le prix doit être d\'au moins 0,01 €.',
            'price.max' => 'Le prix est trop élevé.',
            'promotion.integer' => 'La promotion doit être un nombre entier.',
            'promotion.between' => 'La promotion doit être comprise entre 1 et 90 %.',
        ];
    }
}
