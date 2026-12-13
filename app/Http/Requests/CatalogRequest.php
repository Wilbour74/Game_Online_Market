<?php

namespace App\Http\Requests;

use App\Enums\Launcher;
use App\Models\GameType;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class CatalogRequest extends ListingRequest
{
    public const SORTS = ['name_asc', 'name_desc', 'price_asc', 'price_desc', 'discount_desc', 'newest'];

    public const MAX_GENRES = 20;

    /** Jeux recommandés par le conseiller, désignés par leur nom. */
    public const MAX_NAMES = 20;

    private const PRICE_MESSAGE = 'Le prix doit être un nombre de 0 à 9 999,99 €, avec deux décimales au plus.';

    private const PAGE_MESSAGE = 'Le numéro de page doit être un entier de 1 à 100 000.';

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $price = ['nullable', 'numeric', 'min:0', 'max:9999.99', 'decimal:0,2'];

        return [
            'search' => ['nullable', 'string', 'max:255'],
            'genres' => ['nullable', 'array', 'max:'.self::MAX_GENRES],
            // L'existence est vérifiée dans `after()`, en une seule requête.
            'genres.*' => ['required', 'string', 'distinct'],
            'names' => ['nullable', 'array', 'max:'.self::MAX_NAMES],
            'names.*' => ['required', 'string', 'max:255', 'distinct'],
            'launchers' => ['nullable', 'array', 'max:'.count(Launcher::cases())],
            'launchers.*' => ['required', 'string', 'distinct', Rule::enum(Launcher::class)],
            'price_min' => $price,
            'price_max' => $price,
            'in_stock' => ['nullable', Rule::in(['1'])],
            'discounted' => ['nullable', Rule::in(['1'])],
            'sort' => ['nullable', Rule::in(self::SORTS)],
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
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
            'genres.max' => 'Tu peux choisir 20 genres au plus.',
            'genres.*.required' => 'Les genres choisis sont invalides.',
            'genres.*.string' => 'Les genres choisis sont invalides.',
            'genres.*.distinct' => 'Un genre est choisi deux fois.',
            'names.array' => 'Les jeux recommandés sont invalides.',
            'names.max' => 'Le conseiller peut recommander 20 jeux au plus.',
            'names.*' => 'Les jeux recommandés sont invalides.',
            'launchers.array' => 'Les launchers choisis sont invalides.',
            'launchers.max' => 'Les launchers choisis sont invalides.',
            'launchers.*.required' => 'Les launchers choisis sont invalides.',
            'launchers.*.string' => 'Les launchers choisis sont invalides.',
            'launchers.*.distinct' => 'Un launcher est choisi deux fois.',
            'launchers.*.enum' => 'Un des launchers choisis n\'existe pas.',
            'price_min.*' => self::PRICE_MESSAGE,
            'price_max.*' => self::PRICE_MESSAGE,
            'in_stock.in' => 'Le filtre « En stock » est invalide.',
            'discounted.in' => 'Le filtre « En réduction » est invalide.',
            'sort.in' => 'Ce tri n\'existe pas.',
            'page.*' => self::PAGE_MESSAGE,
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            // Comparé à part : `lte`/`gte` échouent dès que l'autre borne est absente.
            function (Validator $validator): void {
                $min = $this->input('price_min');
                $max = $this->input('price_max');

                if (is_numeric($min) && is_numeric($max) && (float) $min > (float) $max) {
                    $validator->errors()->add('price_min', 'Le prix minimum doit être inférieur ou égal au prix maximum.');
                }
            },
            // Une seule requête quel que soit le nombre de genres, au lieu d'une
            // par genre avec `Rule::exists`. Seulement si la liste est valide par
            // ailleurs : 20 slugs distincts au plus.
            function (Validator $validator): void {
                $genres = $this->input('genres');

                if (! is_array($genres) || $genres === [] || $this->hasGenreErrors($validator)) {
                    return;
                }

                // Mêmes genres que ceux proposés par la page : un genre sans jeu
                // n'a pas de case à décocher, il bloquerait le filtre.
                $found = GameType::query()->whereIn('slug', $genres)->whereHas('games')->count();

                if ($found !== count($genres)) {
                    $validator->errors()->add('genres', 'Un des genres choisis n\'existe pas.');
                }
            },
        ];
    }

    private function hasGenreErrors(Validator $validator): bool
    {
        return collect($validator->errors()->keys())
            ->contains(fn (string $key): bool => $key === 'genres' || str_starts_with($key, 'genres.'));
    }

    /**
     * Les slugs et les launchers sont en minuscules : `GENRE-1` désigne le même
     * genre, `Steam` le même launcher, et les filtres renvoyés à la page gardent
     * la forme canonique. Les espaces de la recherche sont déjà retirés par le
     * middleware `TrimStrings`.
     */
    protected function prepareForValidation(): void
    {
        foreach (['genres', 'launchers'] as $field) {
            $values = $this->input($field);

            if (is_array($values)) {
                $this->merge([
                    $field => array_map(
                        fn (mixed $value): mixed => is_string($value) ? mb_strtolower($value) : $value,
                        $values,
                    ),
                ]);
            }
        }
    }

    /**
     * Filtres validés et normalisés, pour la requête et pour remplir le formulaire.
     *
     * Les launchers suivent l'ordre d'affichage, quel que soit l'ordre des cases
     * cochées : une même sélection donne une seule URL.
     *
     * @return array{search: ?string, genres: list<string>, names: list<string>, launchers: list<string>, price_min: ?float, price_max: ?float, in_stock: bool, discounted: bool, sort: ?string}
     */
    public function filters(): array
    {
        // `+ 0.0` ramène `-0` à `0` : sinon `-0` repart dans les liens de pagination.
        $price = fn (string $key): ?float => $this->validated($key) === null ? null : (float) $this->validated($key) + 0.0;
        $search = $this->validated('search');

        return [
            'search' => $search === null || $search === '' ? null : $search,
            'genres' => array_values($this->validated('genres') ?? []),
            'names' => array_values($this->validated('names') ?? []),
            'launchers' => array_map(
                fn (Launcher $launcher): string => $launcher->value,
                Launcher::sorted($this->validated('launchers') ?? []),
            ),
            'price_min' => $price('price_min'),
            'price_max' => $price('price_max'),
            'in_stock' => $this->validated('in_stock') !== null,
            'discounted' => $this->validated('discounted') !== null,
            'sort' => $this->validated('sort'),
        ];
    }
}
