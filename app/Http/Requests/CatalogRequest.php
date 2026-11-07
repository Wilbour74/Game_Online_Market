<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class CatalogRequest extends ListingRequest
{
    public const SORTS = ['name_asc', 'name_desc', 'price_asc', 'price_desc', 'discount_desc', 'newest'];

    private const PRICE_MESSAGE = 'Le prix doit être un nombre de 0 à 9 999,99 €, avec deux décimales au plus.';

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $price = ['nullable', 'numeric', 'min:0', 'max:9999.99', 'decimal:0,2'];

        return [
            'search' => ['nullable', 'string', 'max:255'],
            'genres' => ['nullable', 'array', 'max:20'],
            'genres.*' => ['required', 'string', 'distinct', Rule::exists('game_types', 'slug')],
            'price_min' => $price,
            'price_max' => $price,
            'in_stock' => ['nullable', Rule::in(['1'])],
            'discounted' => ['nullable', Rule::in(['1'])],
            'sort' => ['nullable', Rule::in(self::SORTS)],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'search.string' => 'La recherche doit être un texte.',
            'search.max' => 'La recherche ne doit pas dépasser 255 caractères.',
            'genres.array' => 'Les genres choisis sont invalides.',
            'genres.max' => 'Vous pouvez choisir 20 genres au plus.',
            'genres.*.required' => 'Les genres choisis sont invalides.',
            'genres.*.string' => 'Les genres choisis sont invalides.',
            'genres.*.distinct' => 'Un genre est choisi deux fois.',
            'genres.*.exists' => 'Un des genres choisis n\'existe pas.',
            'price_min.*' => self::PRICE_MESSAGE,
            'price_max.*' => self::PRICE_MESSAGE,
            'in_stock.in' => 'Le filtre « En stock » est invalide.',
            'discounted.in' => 'Le filtre « En réduction » est invalide.',
            'sort.in' => 'Ce tri n\'existe pas.',
            'page.integer' => 'Le numéro de page doit être un entier positif.',
            'page.min' => 'Le numéro de page doit être un entier positif.',
        ];
    }

    /**
     * Comparé à part : `lte`/`gte` échouent dès que l'autre borne est absente.
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $min = $this->input('price_min');
                $max = $this->input('price_max');

                if (is_numeric($min) && is_numeric($max) && (float) $min > (float) $max) {
                    $validator->errors()->add('price_min', 'Le prix minimum doit être inférieur ou égal au prix maximum.');
                }
            },
        ];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('search'))) {
            $this->merge(['search' => trim($this->input('search'))]);
        }
    }

    /**
     * Filtres validés et normalisés, pour la requête et pour remplir le formulaire.
     *
     * @return array{search: ?string, genres: list<string>, price_min: ?float, price_max: ?float, in_stock: bool, discounted: bool, sort: ?string}
     */
    public function filters(): array
    {
        $price = fn (string $key): ?float => $this->validated($key) === null ? null : (float) $this->validated($key);
        $search = $this->validated('search');

        return [
            'search' => $search === null || $search === '' ? null : $search,
            'genres' => array_values($this->validated('genres') ?? []),
            'price_min' => $price('price_min'),
            'price_max' => $price('price_max'),
            'in_stock' => $this->validated('in_stock') !== null,
            'discounted' => $this->validated('discounted') !== null,
            'sort' => $this->validated('sort'),
        ];
    }
}
