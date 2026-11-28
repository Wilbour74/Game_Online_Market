<?php

namespace App\Http\Requests\Admin;

use App\Enums\SellerStatus;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReviewSellerRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manage', $this->route('user'));
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'decision' => ['required', Rule::in([SellerStatus::APPROVED->value, SellerStatus::REJECTED->value])],
            // Le motif d'un refus est montré au demandeur : il lui dit quoi corriger.
            'reason' => [
                Rule::requiredIf($this->input('decision') === SellerStatus::REJECTED->value),
                'nullable',
                'string',
                'min:5',
                'max:500',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'decision.required' => 'La décision est obligatoire.',
            'decision.in' => 'La décision doit être une approbation ou un refus.',
            'reason.required' => 'Indique le motif du refus : le demandeur le verra.',
            'reason.min' => 'Le motif doit contenir au moins 5 caractères.',
            'reason.max' => 'Le motif ne doit pas dépasser 500 caractères.',
        ];
    }
}
