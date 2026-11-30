<?php

use App\Exceptions\ErrorPage;
use App\Http\Middleware\AuthenticateSession;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnsureUserHasRole;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\SecurityHeaders;
use App\Models\SellerProfile;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Inertia\EncryptHistoryMiddleware;
use Sentry\Laravel\Integration;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [
            // Les pages portent des clés de jeu et des données personnelles : chiffré,
            // l'historique du navigateur devient illisible une fois la session fermée.
            SecurityHeaders::class,
            EncryptHistoryMiddleware::class,
            EnsureAccountIsActive::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
            AuthenticateSession::class,
        ]);
        // Derriere Caddy en prod (TRUSTED_PROXIES=*) : IP client, https et hote
        // viennent des en-tetes X-Forwarded-*. Vide en local : aucun proxy.
        $middleware->trustProxies(
            at: env('TRUSTED_PROXIES') ?: null,
            headers: Request::HEADER_X_FORWARDED_FOR
                | Request::HEADER_X_FORWARDED_HOST
                | Request::HEADER_X_FORWARDED_PORT
                | Request::HEADER_X_FORWARDED_PROTO,
        );
        $middleware->validateCsrfTokens(except: ['stripe/webhook']);

        // Avant la résolution des modèles : un 404 sur un identifiant inexistant
        // doit connaître l'utilisateur et un compte suspendu être déjà déconnecté.
        $middleware->prependToPriorityList(SubstituteBindings::class, EnsureAccountIsActive::class);
        $middleware->prependToPriorityList(SubstituteBindings::class, HandleInertiaRequests::class);

        $middleware->alias([
            'role' => EnsureUserHasRole::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        Integration::handles($exceptions);

        // Les formulaires Inertia gardent leur saisie côté navigateur : rien ne
        // sert à remettre en session un code de clé ou une identité, qui y
        // survivrait à la fermeture du compte (session invité sans user_id).
        $exceptions->dontFlash([
            'code', 'email', 'firstname', 'lastname',
            ...SellerProfile::PERSONAL_FIELDS,
        ]);
        $exceptions->respond(new ErrorPage);
    })->create();
