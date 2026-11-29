<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\User;

class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function manage(User $user, User $target): bool
    {
        return $user->isAdmin();
    }

    /**
     * Un simple acheteur peut demander à devenir vendeur, et un vendeur dont le
     * profil est incomplet peut le compléter.
     */
    public function requestSellerRole(User $user): bool
    {
        return $user->role === UserRole::USER || $user->needsSellerProfile();
    }

    /**
     * La pièce d'identité d'un demandeur : les admins seulement, même son
     * propriétaire ne peut plus la rouvrir une fois déposée.
     */
    public function viewIdentityDocument(User $user, User $target): bool
    {
        return $user->isAdmin();
    }
}
