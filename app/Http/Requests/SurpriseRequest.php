<?php

namespace App\Http\Requests;

use App\Enums\Launcher;
use App\Models\GameType;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Filtres facultatifs du tirage « Surprends-moi ». Le tirage est appelé en
 * JSON par la page : une valeur invalide y renvoie une 422 avec ses messages.
 */
class SurpriseRequest extends FormRequest
{
    /** Budgets proposés, en euros : le prix payé le plus bas du jeu ne les dépasse pas. */
    public const BUDGETS = [10, 20, 30];

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'genre' => ['nullable', 'string', 'max:255', Rule::exists(GameType::class, 'slug')],
            'budget' => ['nullable', Rule::in(array_map('strval', self::BUDGETS))],
            'launcher' => ['nullable', 'string', Rule::enum(Launcher::class)],
            'discounted' => ['nullable', Rule::in(['1'])],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'genre.string' => 'Le genre choisi est invalide.',
            'genre.max' => 'Le genre choisi est invalide.',
            'genre.exists' => 'Ce genre n’existe pas.',
            'budget.in' => 'Le budget doit être de 10, 20 ou 30 €.',
            'launcher.string' => 'Le launcher choisi est invalide.',
            'launcher.enum' => 'Ce launcher n’existe pas.',
            'discounted.in' => 'Le filtre « En promotion » est invalide.',
        ];
    }

    /**
     * Les slugs et les launchers sont en minuscules : `ACTION` désigne le même
     * genre, `Steam` le même launcher.
     */
    protected function prepareForValidation(): void
    {
        foreach (['genre', 'launcher'] as $field) {
            $value = $this->input($field);

            if (is_string($value)) {
                $this->merge([$field => mb_strtolower($value)]);
            }
        }
    }

    /**
     * @return array{genre: ?string, budget: ?int, launcher: ?string, discounted: bool}
     */
    public function filters(): array
    {
        $genre = $this->validated('genre');
        $budget = $this->validated('budget');
        $launcher = $this->validated('launcher');

        return [
            'genre' => $genre === null || $genre === '' ? null : $genre,
            'budget' => $budget === null || $budget === '' ? null : (int) $budget,
            'launcher' => $launcher === null || $launcher === '' ? null : $launcher,
            'discounted' => $this->validated('discounted') !== null,
        ];
    }
}
