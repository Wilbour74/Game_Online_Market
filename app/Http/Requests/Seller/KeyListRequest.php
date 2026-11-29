<?php

namespace App\Http\Requests\Seller;

use App\Enums\GameKeyStatus;
use App\Http\Requests\ListingRequest;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

class KeyListRequest extends ListingRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'status' => ['nullable', Rule::enum(GameKeyStatus::class)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'status.enum' => 'Ce statut de clé n\'existe pas.',
        ];
    }
}
