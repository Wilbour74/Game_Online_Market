<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;

class SearchRequest extends ListingRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:255'],
            'q' => ['nullable', 'string', 'max:255'],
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
            'q.string' => 'La recherche doit être un texte.',
            'q.max' => 'La recherche ne doit pas dépasser 255 caractères.',
        ];
    }
}
