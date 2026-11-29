<?php

namespace App\Exceptions;

use App\Http\Middleware\AuthenticateSession;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Rend les erreurs HTTP avec la page Inertia `Error`. En local, une erreur 500
 * garde l'écran de debug de Laravel.
 */
class ErrorPage
{
    private const STATUSES = [403, 404, 405, 429, 503];

    public function __invoke(Response $response, Throwable $exception, Request $request): Response
    {
        $status = $response->getStatusCode();

        if ($request->expectsJson()) {
            return $response;
        }

        if ($exception instanceof AuthenticationException) {
            return $this->sessionExpired($response, $request);
        }

        if ($status === 419) {
            return back(303)->with('error', 'La page a expiré. Réessaie.');
        }

        if (! in_array($status, self::STATUSES, true) && ($status !== 500 || app()->environment('local'))) {
            return $response;
        }

        $page = Inertia::render('Error', ['status' => $status])
            ->toResponse($request)
            ->setStatusCode($status);

        if ($response->headers->has('Allow')) {
            $page->headers->set('Allow', $response->headers->get('Allow'));
        }

        return $page;
    }

    /**
     * Une écriture sans session perdrait sinon sa réponse : Inertia rejouerait le
     * PATCH sur un 302, et l'utilisateur ne saurait pas que rien n'est enregistré.
     */
    private function sessionExpired(Response $response, Request $request): Response
    {
        if ($request->isMethodSafe() || ! $response instanceof RedirectResponse) {
            return $response;
        }

        return $response->setStatusCode(303)->with('error', AuthenticateSession::EXPIRED_MESSAGE);
    }
}
