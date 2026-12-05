<?php

namespace App\Http\Requests;

use App\Support\WithdrawalWaiver;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StartPaymentRequest extends FormRequest
{
    private const STALE_WAIVER = 'Le texte de renonciation a changé. Recharge la page pour lire la version à jour avant de payer.';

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
            'waiver.version' => ['required', 'string', 'in:'.WithdrawalWaiver::VERSION],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'accepted.required' => 'Tu dois accepter la livraison immédiate et la renonciation au droit de rétractation pour payer.',
            'accepted.accepted' => 'Tu dois accepter la livraison immédiate et la renonciation au droit de rétractation pour payer.',
            'waiver.version.required' => self::STALE_WAIVER,
            'waiver.version.string' => self::STALE_WAIVER,
            'waiver.version.in' => self::STALE_WAIVER,
        ];
    }
}
