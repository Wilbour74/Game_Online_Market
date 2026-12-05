<?php

namespace App\Http\Requests;

use App\Enums\KeyReportReason;
use App\Models\KeyReport;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class KeyReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('report', $this->route('order'));
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'reason' => ['required', Rule::enum(KeyReportReason::class)],
            'description' => ['required', 'string', 'max:'.KeyReport::DESCRIPTION_MAX],
            // SVG exclu : une capture est une image matricielle, jamais un document actif.
            'screenshot' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:'.KeyReport::SCREENSHOT_MAX_KB],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'reason.required' => 'Choisis le motif du signalement.',
            'reason.enum' => 'Choisis un motif dans la liste.',
            'description.required' => 'Décris le problème rencontré.',
            'description.string' => 'Ta description doit être du texte.',
            'description.max' => 'Ta description ne peut pas dépasser '.KeyReport::DESCRIPTION_MAX.' caractères.',
            'screenshot.file' => 'La capture doit être une image.',
            'screenshot.uploaded' => 'La capture n’a pas pu être envoyée : elle dépasse 2 Mo.',
            'screenshot.mimes' => 'La capture doit être une image JPG, PNG ou WebP.',
            'screenshot.max' => 'La capture ne peut pas dépasser 2 Mo.',
        ];
    }
}
