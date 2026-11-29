<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

class PeriodRequest extends ListingRequest
{
    private const DEFAULT_PERIOD = 30;

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'period' => ['nullable', 'integer', Rule::in([7, 30, 90])],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'period.integer' => 'La période doit être de 7, 30 ou 90 jours.',
            'period.in' => 'La période doit être de 7, 30 ou 90 jours.',
        ];
    }

    public function period(): int
    {
        return (int) ($this->validated('period') ?? self::DEFAULT_PERIOD);
    }
}
