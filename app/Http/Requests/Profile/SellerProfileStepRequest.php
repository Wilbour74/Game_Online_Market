<?php

namespace App\Http\Requests\Profile;

use App\Enums\SellerType;
use App\Models\SellerProfile;
use App\Models\User;
use App\Rules\Iban;
use App\Rules\Siren;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Une des trois premières étapes de l'inscription vendeur : type de compte,
 * identité, IBAN. Les engagements de la 4e étape ont leur propre requête.
 */
class SellerProfileStepRequest extends FormRequest
{
    public const DOCUMENT_MAX_KB = 5120;

    /** Noms que personne d'autre que la plateforme ne peut porter. */
    private const RESERVED_NAMES = ['ggdeals', 'admin', 'support', 'moderateur'];

    public function authorize(): bool
    {
        return Gate::allows('requestSellerRole', User::class);
    }

    public function step(): int
    {
        return (int) $this->route('step');
    }

    protected function prepareForValidation(): void
    {
        $merge = [];

        // « 732 829 320 » et « fr14 2004 … » sont acceptés : seuls les caractères comptent.
        if (is_string($this->input('siren'))) {
            $merge['siren'] = preg_replace('/\s+/', '', $this->input('siren'));
        }

        if (is_string($this->input('iban'))) {
            $merge['iban'] = Iban::normalize($this->input('iban'));
        }

        $this->merge($merge);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return match ($this->step()) {
            1 => ['type' => ['required', Rule::enum(SellerType::class)]],
            2 => $this->identityRules(),
            default => ['iban' => ['required', 'string', 'max:34', new Iban]],
        };
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    private function identityRules(): array
    {
        $profile = $this->profile();

        $rules = [
            'firstname' => ['required', 'string', 'max:100'],
            'lastname' => ['required', 'string', 'max:100'],
            'birth_date' => [
                'required',
                'date_format:Y-m-d',
                'after:1900-01-01',
                'before_or_equal:'.now()->subYears(18)->toDateString(),
            ],
            'address_line' => ['required', 'string', 'max:255'],
            'postal_code' => ['required', 'regex:/^\d{5}$/'],
            'city' => ['required', 'string', 'max:100'],
            'phone' => [
                'required',
                'string',
                'max:30',
                function (string $attribute, mixed $value, Closure $fail): void {
                    $digits = preg_replace('/\D/', '', (string) $value);

                    if (! preg_match('/^\+?[0-9 .()-]+$/', (string) $value) || strlen($digits) < 9 || strlen($digits) > 15) {
                        $fail('Le numéro de téléphone n\'est pas valide.');
                    }
                },
            ],
            'identity_document' => [
                Rule::requiredIf(! $profile->hasIdentityDocument()),
                'nullable',
                'file',
                'mimes:pdf,jpg,jpeg,png',
                'mimetypes:application/pdf,image/jpeg,image/png',
                'max:'.self::DOCUMENT_MAX_KB,
            ],
        ];

        if ($profile->isProfessional()) {
            return $rules + [
                'company_name' => ['required', 'string', 'max:150', $this->publicNameIsFree($profile)],
                'siren' => ['required', 'string', new Siren],
                'contact_email' => ['required', 'email:rfc', 'max:255'],
            ];
        }

        return $rules + [
            'pseudo' => [
                'required',
                'string',
                'min:3',
                'max:30',
                'regex:/^[\pL\pN._-]+$/u',
                Rule::unique('seller_profiles', 'pseudo')->ignore($profile->id),
                $this->publicNameIsFree($profile),
            ],
        ];
    }

    /**
     * Le nom public (pseudo ou raison sociale) ne doit ni imiter la
     * plateforme, ni être celui d'un autre vendeur, pseudo ou raison sociale.
     */
    private function publicNameIsFree(SellerProfile $profile): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($profile): void {
            $name = mb_strtolower(trim((string) $value));

            if (in_array($name, self::RESERVED_NAMES, true)) {
                $fail('Ce nom est réservé.');

                return;
            }

            $taken = SellerProfile::query()
                ->when($profile->exists, fn ($query) => $query->whereKeyNot($profile->getKey()))
                ->where(fn ($query) => $query
                    ->whereRaw('LOWER(pseudo) = ?', [$name])
                    ->orWhereRaw('LOWER(company_name) = ?', [$name]))
                ->exists();

            if ($taken) {
                $fail('Ce nom est déjà pris.');
            }
        };
    }

    /**
     * Un fichier envoyé mais refusé par PHP (taille au-dessus de `upload_max_filesize`)
     * arrive invalide, et `required` le prend pour absent : on dit alors la vraie cause.
     */
    private function identityDocumentMissingMessage(): string
    {
        $file = $this->file('identity_document');

        if (! $file instanceof UploadedFile || $file->isValid()) {
            return 'Ajoute ta pièce d\'identité.';
        }

        return in_array($file->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
            ? 'La pièce d\'identité ne doit pas dépasser 5 Mo.'
            : 'Le fichier n\'a pas pu être envoyé : réessaie.';
    }

    private function profile(): SellerProfile
    {
        return $this->user()->sellerProfile ?? new SellerProfile;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'type.required' => 'Choisis un type de compte.',
            'type.enum' => 'Choisis un type de compte : particulier ou professionnel.',

            'firstname.required' => 'Indique ton prénom.',
            'lastname.required' => 'Indique ton nom.',
            'firstname.max' => 'Le prénom ne doit pas dépasser 100 caractères.',
            'lastname.max' => 'Le nom ne doit pas dépasser 100 caractères.',
            'birth_date.required' => 'Indique ta date de naissance.',
            'birth_date.date_format' => 'La date de naissance doit avoir le format AAAA-MM-JJ.',
            'birth_date.after' => 'Cette date de naissance n\'est pas valide.',
            'birth_date.before_or_equal' => 'Tu dois avoir 18 ans révolus pour vendre sur ggdeals.',
            'address_line.required' => 'Indique ton adresse.',
            'address_line.max' => 'L\'adresse ne doit pas dépasser 255 caractères.',
            'postal_code.required' => 'Indique ton code postal.',
            'postal_code.regex' => 'Le code postal doit contenir 5 chiffres.',
            'city.required' => 'Indique ta ville.',
            'city.max' => 'La ville ne doit pas dépasser 100 caractères.',
            'phone.required' => 'Indique ton numéro de téléphone.',
            'phone.max' => 'Le numéro de téléphone ne doit pas dépasser 30 caractères.',

            'identity_document.required' => $this->identityDocumentMissingMessage(),
            'identity_document.file' => 'La pièce d\'identité doit être un fichier.',
            'identity_document.uploaded' => $this->identityDocumentMissingMessage(),
            'identity_document.mimes' => 'La pièce d\'identité doit être un PDF, un JPG ou un PNG.',
            'identity_document.mimetypes' => 'La pièce d\'identité doit être un PDF, un JPG ou un PNG.',
            'identity_document.max' => 'La pièce d\'identité ne doit pas dépasser 5 Mo.',

            'company_name.required' => 'Indique la raison sociale.',
            'company_name.max' => 'La raison sociale ne doit pas dépasser 150 caractères.',
            'siren.required' => 'Indique le SIREN.',
            'contact_email.required' => 'Indique l\'e-mail de contact.',
            'contact_email.email' => 'L\'e-mail de contact n\'est pas valide.',
            'contact_email.max' => 'L\'e-mail de contact ne doit pas dépasser 255 caractères.',

            'pseudo.required' => 'Choisis un pseudo : c\'est le seul nom que verront les acheteurs.',
            'pseudo.min' => 'Le pseudo doit contenir au moins 3 caractères.',
            'pseudo.max' => 'Le pseudo ne doit pas dépasser 30 caractères.',
            'pseudo.regex' => 'Le pseudo ne peut contenir que des lettres, des chiffres, des points, des tirets et des soulignés.',
            'pseudo.unique' => 'Ce nom est déjà pris.',

            'iban.required' => 'Indique ton IBAN.',
            'iban.max' => 'L\'IBAN ne doit pas dépasser 34 caractères.',
        ];
    }
}
