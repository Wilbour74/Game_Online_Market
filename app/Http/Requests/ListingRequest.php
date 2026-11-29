<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * Paramètres de requête d'une page en GET. Une valeur invalide renvoie sur la
 * même page sans paramètres, avec le motif en `flash.error`.
 */
abstract class ListingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function failedValidation(Validator $validator): void
    {
        if ($this->expectsJson()) {
            parent::failedValidation($validator);
        }

        throw new HttpResponseException(
            redirect($this->url())->with('error', $validator->errors()->first()),
        );
    }
}
