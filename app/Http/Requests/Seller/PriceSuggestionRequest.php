<?php

namespace App\Http\Requests\Seller;

use App\Enums\Launcher;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PriceSuggestionRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'game_id' => ['required', 'integer', 'exists:games,id'],
            'launcher' => ['required', Rule::enum(Launcher::class)],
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
            'launcher.required' => 'Choisis un launcher.',
            'launcher.enum' => 'Ce launcher n\'existe pas.',
        ];
    }
}
