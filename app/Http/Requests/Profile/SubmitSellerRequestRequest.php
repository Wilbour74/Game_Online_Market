<?php

namespace App\Http\Requests\Profile;

use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * 4e étape : les deux engagements sont obligatoires.
 */
class SubmitSellerRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('requestSellerRole', User::class);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'legal_keys' => ['accepted'],
            'seller_terms' => ['accepted'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'legal_keys.accepted' => 'Tu dois t\'engager à ne vendre que des clés obtenues légalement.',
            'seller_terms.accepted' => 'Tu dois accepter les conditions vendeur.',
        ];
    }
}
