<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StartPaymentRequest extends FormRequest
{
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
            'accepted' => ['required', 'accepted'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'accepted.required' => 'Vous devez accepter la livraison immédiate et la renonciation au droit de rétractation pour payer.',
            'accepted.accepted' => 'Vous devez accepter la livraison immédiate et la renonciation au droit de rétractation pour payer.',
        ];
    }
}
