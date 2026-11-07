<?php

namespace App\Policies;

use App\Models\GamesKeys;
use App\Models\User;

class GamesKeysPolicy
{
    public function update(User $user, GamesKeys $gameKey): bool
    {
        return $gameKey->user_id === $user->id;
    }

    public function delete(User $user, GamesKeys $gameKey): bool
    {
        return $gameKey->user_id === $user->id;
    }

    /**
     * Retrait d'une offre par l'administration, quel que soit son vendeur.
     */
    public function withdraw(User $user, GamesKeys $gameKey): bool
    {
        return $user->isAdmin();
    }

    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }
}
