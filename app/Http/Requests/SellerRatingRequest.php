<?php

namespace App\Http\Requests;

use App\Models\SellerRating;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class SellerRatingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('rate', $this->route('order'));
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'rating' => ['required', 'integer', 'between:'.SellerRating::MIN.','.SellerRating::MAX],
            'comment' => ['nullable', 'string', 'max:'.SellerRating::COMMENT_MAX],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'rating.required' => 'Choisis une note de 1 à 5 étoiles.',
            'rating.integer' => 'Choisis une note de 1 à 5 étoiles.',
            'rating.between' => 'Choisis une note de 1 à 5 étoiles.',
            'comment.max' => 'Ton commentaire ne peut pas dépasser '.SellerRating::COMMENT_MAX.' caractères.',
            'comment.string' => 'Ton commentaire doit être du texte.',
        ];
    }
}
