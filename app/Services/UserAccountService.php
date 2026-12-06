<?php

namespace App\Services;

use App\Enums\GameKeyStatus;
use App\Enums\SellerStatus;
use App\Enums\UserRole;
use App\Exceptions\AccountActionRefused;
use App\Models\GameActivity;
use App\Models\GamesKeys;
use App\Models\User;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class UserAccountService
{
    private const DEADLOCK_ATTEMPTS = 3;

    private const INTEGRITY_VIOLATION = '23000';

    public function __construct(private readonly SellerProfileService $profiles) {}

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function updateProfile(User $user, array $attributes): void
    {
        $user->fill($attributes);
        $user->name = User::fullName($user->firstname, $user->lastname);

        if ($user->isDirty('email')) {
            $this->forgetResetTokens($user->getOriginal('email'));
            $user->email_verified_at = null;
        }

        $user->save();
    }

    public function changeRole(User $actor, User $target, UserRole $role): void
    {
        if ($actor->is($target)) {
            throw new AccountActionRefused('Tu ne peux pas changer ton propre rôle.');
        }

        $this->lockingAdmins(function () use ($target, $role): void {
            $target->refresh();
            $this->ensureNotAnonymized($target);

            // Un acheteur ne devient vendeur qu'avec un dossier complet et jugé : sa demande
            // en attente se valide dans la revue, pas par un simple changement de rôle.
            if ($role === UserRole::SELLER && $target->role === UserRole::USER
                && ($target->seller_status === SellerStatus::PENDING || ! $target->hasCompleteSellerProfile())) {
                throw new AccountActionRefused('Valide d’abord sa demande vendeur dans la revue.');
            }

            if ($target->isAdmin() && $role !== UserRole::ADMIN && $this->isLastActiveAdmin($target)) {
                throw new AccountActionRefused('Impossible de retirer le rôle du dernier administrateur.');
            }

            if ($role === UserRole::USER && $target->role === UserRole::SELLER) {
                // Il perd l'accès à /seller/* : ses offres ne restent pas en vente.
                // Ses clés vendues restent, leurs litiges se gèrent côté admin.
                $this->withdrawUnsoldKeys($target);
            }

            $target->role = $role;
            $target->seller_status = $role === UserRole::SELLER ? SellerStatus::APPROVED : null;
            $target->save();
        });
    }

    public function setSuspended(User $actor, User $target, bool $suspended): void
    {
        if ($suspended && $actor->is($target)) {
            throw new AccountActionRefused('Tu ne peux pas suspendre ton propre compte.');
        }

        $this->lockingAdmins(function () use ($target, $suspended): void {
            $target->refresh();
            $this->ensureNotAnonymized($target);

            if ($suspended && $target->isAdmin() && $this->isLastActiveAdmin($target)) {
                throw new AccountActionRefused('Impossible de suspendre le dernier administrateur actif.');
            }

            $target->suspended_at = $suspended ? ($target->suspended_at ?? now()) : null;
            $target->save();
        });
    }

    public function reviewSellerRequest(User $target, SellerStatus $decision, ?string $reason = null): void
    {
        $this->lockingUser($target, function (User $user) use ($decision, $reason): void {
            $this->ensureNotAnonymized($user);

            if ($user->seller_status !== SellerStatus::PENDING) {
                throw new AccountActionRefused('Aucune demande vendeur en attente pour ce compte.');
            }

            if ($decision === SellerStatus::APPROVED) {
                if (! $user->hasCompleteSellerProfile()) {
                    throw new AccountActionRefused('Le dossier de ce demandeur est incomplet : refuse la demande en indiquant ce qui manque.');
                }

                $this->profiles->clearRejection($user);
            } else {
                $this->profiles->reject($user, trim((string) $reason));
            }

            $user->seller_status = $decision;

            if ($decision === SellerStatus::APPROVED && $user->role === UserRole::USER) {
                $user->role = UserRole::SELLER;
            }

            $user->save();
        });
    }

    /**
     * Dépose la demande vendeur d'un acheteur dont le dossier est complet. Un
     * vendeur déjà approuvé qui complète son profil garde son rôle et son
     * statut : il n'y a rien à faire valider.
     */
    public function requestSellerRole(User $requester): void
    {
        $this->lockingUser($requester, function (User $user): void {
            if ($user->seller_status === SellerStatus::PENDING) {
                throw new AccountActionRefused('Ta demande est déjà en attente de validation.');
            }

            if (! $user->hasCompleteSellerProfile()) {
                throw new AccountActionRefused('Ton dossier est incomplet : reprends les étapes de l\'inscription.');
            }

            if ($user->role === UserRole::SELLER) {
                return;
            }

            $this->profiles->clearRejection($user);

            $user->seller_status = SellerStatus::PENDING;
            $user->seller_requested_at = now();
            $user->save();
        });
    }

    /**
     * Supprime le compte, ou l'anonymise s'il a un historique à conserver.
     * L'appelant déconnecte l'utilisateur seulement après la réussite.
     */
    public function close(User $user): void
    {
        try {
            $this->removeOrAnonymize($user);
        } catch (QueryException $exception) {
            // Une vente vient de toucher une clé du compte : la base refuse de
            // l'effacer (restrictOnDelete) et la transaction a tout annulé.
            if ((string) $exception->getCode() !== self::INTEGRITY_VIOLATION) {
                throw $exception;
            }

            throw new AccountActionRefused('Une vente est en cours sur ton compte. Réessaie dans un instant.');
        }
    }

    private function removeOrAnonymize(User $user): void
    {
        $this->lockingAdmins(function () use ($user): void {
            $user->refresh();

            if ($user->isAdmin() && $this->isLastActiveAdmin($user)) {
                throw new AccountActionRefused('Le dernier administrateur ne peut pas supprimer son compte.');
            }

            DB::table('sessions')->where('user_id', $user->id)->delete();
            $this->forgetResetTokens($user->email);
            $user->notifications()->delete();
            // L'activité de navigation ne sert qu'aux recommandations : elle
            // part aussi quand le compte est seulement anonymisé.
            GameActivity::query()->where('user_id', $user->id)->delete();

            // Un vendeur pro au dossier complet est anonymisé, jamais supprimé :
            // le DSA (art. 30, §5) impose de garder son dossier 6 mois.
            if ($this->hasHistory($user) || $this->hasLegalSellerData($user)) {
                $this->anonymize($user);

                return;
            }

            GamesKeys::forgetAbandonedCheckouts($user->gameKeys()->pluck('id'));
            $this->profiles->erase($user, keepLegalData: false);
            $user->delete();

            // Sans jeton, la déconnexion n'essaie pas de le renouveler, ce qui
            // recréerait la ligne de l'utilisateur supprimé.
            $user->setRememberToken(null);
        });
    }

    private function hasHistory(User $user): bool
    {
        return $user->orders()->exists()
            || $user->gameKeys()
                ->where(fn ($keys) => $keys
                    ->where('status', '!=', GameKeyStatus::AVAILABLE)
                    ->orWhereHas('orders'))
                ->exists();
    }

    private function hasLegalSellerData(User $user): bool
    {
        $profile = $user->sellerProfile;

        return $profile !== null && $profile->isProfessional() && $profile->isComplete();
    }

    /**
     * Retire les clés en vente sans commande : le vendeur n'a plus (ou plus le
     * droit d'avoir) d'offre. Les clés vendues ou réservées restent.
     */
    private function withdrawUnsoldKeys(User $user): void
    {
        $keys = $user->gameKeys()
            ->where('status', GameKeyStatus::AVAILABLE)
            ->whereDoesntHave('orders');

        GamesKeys::forgetAbandonedCheckouts((clone $keys)->pluck('id'));
        $keys->delete();
    }

    private function anonymize(User $user): void
    {
        $this->withdrawUnsoldKeys($user);

        // DSA, art. 30, §5 : le dossier d'un vendeur pro est gardé 6 mois après
        // la fin de la relation, qu'il ait vendu ou non. Un particulier n'est pas
        // concerné : erase() efface alors tout.
        $this->profiles->erase($user, keepLegalData: true);

        $randomPart = Str::lower(Str::random(24));

        $user->forceFill([
            'name' => User::ANONYMIZED_NAME,
            'firstname' => '',
            'lastname' => '',
            'email' => "deleted-{$user->id}-{$randomPart}@".User::ANONYMIZED_EMAIL_DOMAIN,
            'email_verified_at' => null,
            'password' => Str::random(64),
            'remember_token' => null,
            'role' => UserRole::USER,
            'seller_status' => null,
            'seller_requested_at' => null,
            'anonymized_at' => now(),
        ])->save();
    }

    private function forgetResetTokens(string $email): void
    {
        DB::table('password_reset_tokens')->where('email', $email)->delete();
    }

    private function ensureNotAnonymized(User $target): void
    {
        if ($target->isAnonymized()) {
            throw new AccountActionRefused('Ce compte a été anonymisé.');
        }
    }

    private function isLastActiveAdmin(User $admin): bool
    {
        return ! User::query()->activeAdmins()->whereKeyNot($admin->id)->exists();
    }

    /**
     * Sérialise les actions sur les admins : deux admins qui se rétrogradent en
     * même temps ne doivent pas laisser la plateforme sans administrateur.
     */
    private function lockingAdmins(Closure $callback): void
    {
        DB::transaction(function () use ($callback): void {
            User::query()->where('role', UserRole::ADMIN)->orderBy('id')->lockForUpdate()->pluck('id');

            $callback();
        }, self::DEADLOCK_ATTEMPTS);
    }

    /**
     * Applique une décision sur l'état réel du compte, pas sur celui lu au début
     * de la requête : deux décisions simultanées ne doivent pas se mélanger.
     */
    private function lockingUser(User $user, Closure $callback): void
    {
        DB::transaction(function () use ($user, $callback): void {
            $callback(User::query()->lockForUpdate()->findOrFail($user->id));
        }, self::DEADLOCK_ATTEMPTS);
    }
}
