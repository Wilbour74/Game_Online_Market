<?php

namespace App\Http\Requests;

use App\Enums\Launcher;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

/**
 * Launchers que la fiche d'un jeu met en avant : ceux du filtre du catalogue,
 * transmis par la carte. Mêmes règles que `CatalogRequest`.
 */
class GameShowRequest extends ListingRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'launchers' => ['nullable', 'array', 'max:'.count(Launcher::cases())],
            'launchers.*' => ['required', 'string', 'distinct', Rule::enum(Launcher::class)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'launchers.array' => 'Les launchers choisis sont invalides.',
            'launchers.max' => 'Les launchers choisis sont invalides.',
            'launchers.*.required' => 'Les launchers choisis sont invalides.',
            'launchers.*.string' => 'Les launchers choisis sont invalides.',
            'launchers.*.distinct' => 'Un launcher est choisi deux fois.',
            'launchers.*.enum' => 'Un des launchers choisis n\'existe pas.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $values = $this->input('launchers');

        if (is_array($values)) {
            $this->merge(['launchers' => array_map(
                fn (mixed $value): mixed => is_string($value) ? mb_strtolower($value) : $value,
                $values,
            )]);
        }
    }

    /**
     * @return list<Launcher> dans l'ordre d'affichage, sans doublon
     */
    public function launchers(): array
    {
        return Launcher::sorted($this->validated('launchers') ?? []);
    }
}
