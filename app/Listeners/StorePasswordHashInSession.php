<?php

namespace App\Listeners;

use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Auth;

/**
 * AuthenticateSession n'écrit l'empreinte du mot de passe qu'à la requête qui
 * suit la connexion. L'écrire dès la connexion ferme aussi une session restée
 * sans requête quand le mot de passe change.
 */
class StorePasswordHashInSession
{
    public function handle(Login $event): void
    {
        $guard = Auth::guard($event->guard);

        $guard->getSession()->put(
            "password_hash_{$event->guard}",
            $guard->hashPasswordForCookie($event->user->getAuthPassword()),
        );
    }
}
