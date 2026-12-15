<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * En-têtes de sécurité posés sur chaque réponse.
 *
 * - Anti-clickjacking : aucune page ne s'affiche dans une frame (X-Frame-Options
 *   + CSP `frame-ancestors 'none'`, bloquante).
 * - Une CSP complète est servie en mode **Report-Only** (Content-Security-Policy-Report-Only)
 *   pour observer les violations sans rien casser en prod. Voir ci-dessous pour
 *   passer en mode bloquant.
 * - Durcissements divers : nosniff, Referrer-Policy, Permissions-Policy, HSTS.
 * - La divulgation de version (`X-Powered-By`) est retirée.
 *
 * Un en-tête déjà posé en amont (ex. la CSP `sandbox` des captures de signalement)
 * n'est jamais écrasé.
 */
class SecurityHeaders
{
    /**
     * Politique CSP complète, servie d'ABORD en Report-Only.
     *
     * Adaptée à une app Inertia + Vite (assets same-origin), Stripe (paiement par
     * redirection vers Checkout) et Sentry/GlitchTip (reporting d'erreurs).
     *
     * --- Pour passer en mode BLOQUANT (après observation des rapports) ---
     * 1. Laisser tourner quelques jours en Report-Only et collecter les violations
     *    (console navigateur, ou un endpoint `report-uri`/`report-to` si branché).
     * 2. Resserrer ce qui est large : remplacer `connect-src https:` par les hôtes
     *    réels (ton DSN Sentry/GlitchTip, l'API Stripe le cas échéant) ; viser à
     *    retirer `'unsafe-inline'` de `style-src` (styles liés Vue) via des nonces.
     * 3. Une fois la politique propre, émettre le MÊME contenu sous l'en-tête
     *    bloquant `Content-Security-Policy` : déplacer la valeur de `self::CSP`
     *    de la boucle Report-Only vers une pose en `Content-Security-Policy`
     *    (en conservant `frame-ancestors 'none'` déjà bloquant).
     */
    private const CSP =
        "default-src 'self'; "
        ."base-uri 'self'; "
        ."object-src 'none'; "
        ."frame-ancestors 'none'; "
        ."form-action 'self' https://checkout.stripe.com; "
        ."script-src 'self'; "
        ."style-src 'self' 'unsafe-inline'; "
        ."img-src 'self' data: https:; "
        ."font-src 'self' data:; "
        ."connect-src 'self' https:; "
        ."frame-src 'self' https://js.stripe.com https://checkout.stripe.com; "
        ."worker-src 'self' blob:";

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        foreach ([
            'X-Frame-Options' => 'DENY',
            // CSP bloquante minimale : la protection anti-clickjacking reste active.
            'Content-Security-Policy' => "frame-ancestors 'none'",
            // Politique complète en observation : ne bloque rien, remonte les violations.
            'Content-Security-Policy-Report-Only' => self::CSP,
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            // Désactive par défaut les API navigateur sensibles (aucune n'est utilisée).
            'Permissions-Policy' => 'accelerometer=(), autoplay=(), camera=(), display-capture=(), '
                .'encrypted-media=(), fullscreen=(self), geolocation=(), gyroscope=(), '
                .'magnetometer=(), microphone=(), midi=(), payment=(), usb=()',
        ] as $name => $value) {
            if (! $response->headers->has($name)) {
                $response->headers->set($name, $value);
            }
        }

        // HSTS seulement en https (donc jamais en HTTP simple ni en local).
        // includeSubDomains : couvre les sous-domaines. `preload` n'est PAS ajouté
        // (soumission à la liste préchargée = décision du mainteneur, difficile à annuler).
        if ($request->isSecure() && ! $response->headers->has('Strict-Transport-Security')) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        // Ne pas divulguer la version de PHP/serveur.
        $response->headers->remove('X-Powered-By');

        return $response;
    }
}
