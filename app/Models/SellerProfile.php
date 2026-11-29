<?php

namespace App\Models;

use App\Enums\SellerType;
use Database\Factories\SellerProfileFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SellerProfile extends Model
{
    /** @use HasFactory<SellerProfileFactory> */
    use HasFactory;

    /** Disque privé des pièces d'identité : hors du dossier public. */
    public const DISK = 'seller_documents';

    public const STEPS = 4;

    /**
     * Champs d'identité et de paiement : exclus des logs et de Sentry, et jamais
     * remis en session après une erreur de validation.
     *
     * @var list<string>
     */
    public const PERSONAL_FIELDS = [
        'birth_date', 'address_line', 'postal_code', 'city', 'phone', 'pseudo',
        'company_name', 'siren', 'contact_email', 'identity_document', 'identity_document_path', 'iban',
    ];

    /** Engagement affiché sur la fiche d'un vendeur pro. */
    public const COMMITMENT = 'Ce vendeur s\'est engagé à ne vendre que des clés obtenues légalement.';

    protected $fillable = [
        'type',
        'firstname',
        'lastname',
        'birth_date',
        'address_line',
        'postal_code',
        'city',
        'phone',
        'pseudo',
        'company_name',
        'siren',
        'contact_email',
        'identity_document_path',
        'iban',
        'commitments_accepted_at',
        'rejection_reason',
        'retained_until',
    ];

    /** Rien de tout cela ne doit sortir d'un `toArray`, d'un log ou d'un rapport d'erreur. */
    protected $hidden = [
        'firstname',
        'lastname',
        'birth_date',
        'address_line',
        'postal_code',
        'city',
        'phone',
        'contact_email',
        'siren',
        'identity_document_path',
        'iban',
    ];

    protected function casts(): array
    {
        return [
            'type' => SellerType::class,
            'birth_date' => 'date',
            'iban' => 'encrypted',
            'commitments_accepted_at' => 'datetime',
            'retained_until' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isProfessional(): bool
    {
        return $this->type === SellerType::PROFESSIONAL;
    }

    /**
     * Étapes dont les champs ne sont pas tous renseignés, la 4e étant
     * l'acceptation des engagements.
     *
     * @return list<int>
     */
    public function missingSteps(): array
    {
        return array_values(array_filter(
            range(1, self::STEPS),
            fn (int $step): bool => ! $this->stepIsDone($step),
        ));
    }

    public function stepIsDone(int $step): bool
    {
        return match ($step) {
            1 => $this->type !== null,
            2 => $this->identityIsDone(),
            3 => filled($this->iban),
            4 => $this->commitments_accepted_at !== null,
            default => false,
        };
    }

    public function isComplete(): bool
    {
        return $this->missingSteps() === [];
    }

    /** Nom montré aux acheteurs : la raison sociale d'un pro, le pseudo d'un particulier. */
    public function publicName(): ?string
    {
        return $this->isProfessional() ? $this->company_name : $this->pseudo;
    }

    /**
     * Ancre publique de l'encart « Qui vend ? » : un condensé, jamais l'id
     * séquentiel du profil.
     */
    public function publicRef(): string
    {
        return substr(hash_hmac('sha256', (string) $this->id, (string) config('app.key')), 0, 12);
    }

    /** `FR76 •••• •••• 1234` : seuls le pays, la clé et les 4 derniers caractères restent visibles. */
    public function maskedIban(): ?string
    {
        $iban = $this->iban;

        if (blank($iban) || strlen($iban) < 8) {
            return null;
        }

        return substr($iban, 0, 4).' •••• •••• '.substr($iban, -4);
    }

    public function hasIdentityDocument(): bool
    {
        return filled($this->identity_document_path);
    }

    private function identityIsDone(): bool
    {
        $common = filled($this->firstname) && filled($this->lastname) && $this->birth_date !== null
            && filled($this->address_line) && filled($this->postal_code) && filled($this->city)
            && filled($this->phone) && $this->hasIdentityDocument();

        return $common && match ($this->type) {
            SellerType::PROFESSIONAL => filled($this->company_name) && filled($this->siren) && filled($this->contact_email),
            SellerType::INDIVIDUAL => filled($this->pseudo),
            default => false,
        };
    }
}
