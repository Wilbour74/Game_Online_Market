<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class EnsureAccountIsActive
{
    /**
     * Ferme la session d'un compte suspendu ou anonymisé, dès sa requête suivante.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null || ! $user->isBlocked()) {
            return $next($request);
        }

        $message = $user->isAnonymized() ? 'Ce compte a été supprimé.' : 'Votre compte est suspendu.';

        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();
        Inertia::clearHistory();

        if ($request->expectsJson()) {
            abort(401);
        }

        // 303 : la requête d'origine peut être un PATCH ou un DELETE d'Inertia.
        return redirect()->route('login', [], 303)->with('error', $message);
    }
}
