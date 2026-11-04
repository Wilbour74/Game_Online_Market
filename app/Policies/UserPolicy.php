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
     * Seul un simple acheteur peut demander à devenir vendeur.
     */
    public function requestSellerRole(User $user): bool
    {
        return $user->role === UserRole::USER;
    }
}
