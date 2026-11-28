<?php

namespace App\Http\Requests\Seller;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateGameKeyRequest extends FormRequest
{
    use GameKeyOfferRules;

    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('gameKey'));
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return $this->offerRules();
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return $this->offerMessages();
    }
}
