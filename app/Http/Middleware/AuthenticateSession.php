<?php

namespace App\Http\Middleware;

use Illuminate\Auth\AuthenticationException;
use Illuminate\Session\Middleware\AuthenticateSession as BaseAuthenticateSession;
use Inertia\Inertia;

class AuthenticateSession extends BaseAuthenticateSession
{
    public const EXPIRED_MESSAGE = 'Votre session a expiré. Reconnectez-vous.';

    /**
     * Ferme une session dont le mot de passe a changé, en disant pourquoi : la
     * session vidée par le parent ne garde sinon aucun message.
     */
    protected function logout($request)
    {
        try {
            parent::logout($request);
        } catch (AuthenticationException $exception) {
            $request->session()->flash('error', self::EXPIRED_MESSAGE);
            Inertia::clearHistory();

            throw $exception;
        }
    }
}
