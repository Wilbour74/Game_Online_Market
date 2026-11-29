<?php

namespace App\Services;

use App\Enums\SellerType;
use App\Models\SellerProfile;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Données d'identité des vendeurs : brouillon par étapes, pièce d'identité sur
 * le disque privé, effacement.
 */
class SellerProfileService
{
    /** DSA, article 30 : les données d'un vendeur pro sont gardées 6 mois après la fin de la relation. */
    public const RETENTION_MONTHS = 6;

    public function profileFor(User $user): SellerProfile
    {
        if ($user->sellerProfile === null) {
            $user->setRelation('sellerProfile', $user->sellerProfile()->firstOrNew());
        }

        return $user->sellerProfile;
    }

    /**
     * Étape à ouvrir : la première dont les champs manquent parmi les trois
     * premières, sinon celle des engagements. C'est aussi la plus lointaine
     * que le brouillon permet d'atteindre.
     */
    public function furthestStep(SellerProfile $profile): int
    {
        foreach (range(1, SellerProfile::STEPS - 1) as $step) {
            if (! $profile->stepIsDone($step)) {
                return $step;
            }
        }

        return SellerProfile::STEPS;
    }

    /**
     * Enregistre une des trois premières étapes dans le brouillon.
     *
     * @param  array<string, mixed>  $data  champs déjà validés de l'étape
     */
    public function saveStep(User $user, int $step, array $data, ?UploadedFile $document = null): SellerProfile
    {
        $profile = $this->profileFor($user);
        $previousDocument = $profile->identity_document_path;

        match ($step) {
            1 => $this->fillType($profile, SellerType::from($data['type'])),
            2 => $profile->fill($this->identityAttributes($profile, $data)),
            default => $profile->fill(['iban' => $data['iban']]),
        };

        if ($step === 2 && $document !== null) {
            $profile->identity_document_path = $this->store($document);
        }

        $profile->save();

        if ($previousDocument !== null && $previousDocument !== $profile->identity_document_path) {
            $this->deleteDocument($previousDocument);
        }

        return $profile;
    }

    public function acceptCommitments(User $user): SellerProfile
    {
        $profile = $this->profileFor($user);
        $profile->commitments_accepted_at = now();
        $profile->save();

        return $profile;
    }

    /**
     * Refus : le motif est montré au demandeur, et les engagements devront être
     * acceptés de nouveau à la prochaine demande.
     */
    public function reject(User $user, string $reason): void
    {
        $profile = $this->profileFor($user);
        $profile->rejection_reason = $reason;
        $profile->commitments_accepted_at = null;
        $profile->save();
    }

    public function clearRejection(User $user): void
    {
        $profile = $user->sellerProfile;

        if ($profile?->rejection_reason !== null) {
            $profile->update(['rejection_reason' => null]);
        }
    }

    /**
     * Efface les données du compte qui ferme.
     *
     * Un vendeur pro garde ce que l'article 30 du DSA impose de conserver
     * (identité, adresse, contacts, SIREN, pièce d'identité, IBAN) pendant
     * 6 mois, après quoi `purgeExpired` les efface. Tout le reste, et tout ce
     * qui concerne un particulier, part tout de suite.
     */
    public function erase(User $user, bool $keepLegalData): void
    {
        $profile = $user->sellerProfile;

        if ($profile === null) {
            return;
        }

        if ($keepLegalData && $profile->isProfessional() && $profile->isComplete()) {
            $profile->forceFill([
                'birth_date' => null,
                'pseudo' => null,
                'rejection_reason' => null,
                'retained_until' => now()->addMonths(self::RETENTION_MONTHS),
            ])->save();

            return;
        }

        $this->destroy($profile);
    }

    /**
     * @return int nombre de profils effacés
     */
    public function purgeExpired(): int
    {
        $expired = SellerProfile::query()->where('retained_until', '<=', now())->get();

        $expired->each(fn (SellerProfile $profile) => $this->destroy($profile));

        return $expired->count();
    }

    private function destroy(SellerProfile $profile): void
    {
        $path = $profile->identity_document_path;

        $profile->delete();

        if ($path !== null) {
            $this->deleteDocument($path);
        }
    }

    private function fillType(SellerProfile $profile, SellerType $type): void
    {
        $profile->type = $type;

        if ($type === SellerType::INDIVIDUAL) {
            $profile->fill(['company_name' => null, 'siren' => null, 'contact_email' => null]);
        } else {
            $profile->pseudo = null;
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function identityAttributes(SellerProfile $profile, array $data): array
    {
        $attributes = array_intersect_key($data, array_flip([
            'firstname', 'lastname', 'birth_date', 'address_line', 'postal_code', 'city', 'phone',
        ]));

        return $profile->isProfessional()
            ? $attributes + array_intersect_key($data, array_flip(['company_name', 'siren', 'contact_email']))
            : $attributes + array_intersect_key($data, array_flip(['pseudo']));
    }

    private function store(UploadedFile $document): string
    {
        // Nom aléatoire et extension déduite du contenu : le nom envoyé par le
        // navigateur n'est jamais repris.
        return (string) Storage::disk(SellerProfile::DISK)->putFile('identity', $document);
    }

    private function deleteDocument(string $path): void
    {
        Storage::disk(SellerProfile::DISK)->delete($path);
    }
}
