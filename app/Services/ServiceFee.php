<?php

namespace App\Services;

/**
 * Frais de service de ggdeals : un pourcentage du prix payé de chaque clé
 * (promotion déduite), arrondi au centime, avec un minimum par clé. C'est le
 * seul endroit qui les calcule : fiche, panier, Stripe, commande et seed s'en
 * servent. Réglages : `GGDEALS_SERVICE_FEE_PERCENT` et `GGDEALS_SERVICE_FEE_MIN`.
 */
class ServiceFee
{
    /**
     * Frais d'une clé, en euros.
     */
    public static function for(float $price): float
    {
        if (! self::enabled() || $price <= 0) {
            return 0.0;
        }

        $fee = round($price * self::percent() / 100, 2);

        return round(max($fee, self::minimum()), 2);
    }

    /**
     * Prix final d'une clé, frais compris, en euros.
     */
    public static function priceWithFee(float $price): float
    {
        return round($price + self::for($price), 2);
    }

    /**
     * Frais cumulés de plusieurs clés, en centimes : chaque clé porte ses frais,
     * arrondis un par un, comme sur la commande.
     *
     * @param  iterable<float|int|string>  $prices  prix payés, en euros
     */
    public static function totalCents(iterable $prices): int
    {
        $cents = 0;

        foreach ($prices as $price) {
            $cents += (int) round(self::for((float) $price) * 100);
        }

        return $cents;
    }

    /**
     * À 0 (pourcentage et minimum), aucun frais n'existe et rien ne s'affiche.
     */
    public static function enabled(): bool
    {
        return self::percent() > 0 || self::minimum() > 0;
    }

    private static function percent(): float
    {
        return max(0.0, (float) config('services.service_fee.percent', 0));
    }

    private static function minimum(): float
    {
        return max(0.0, (float) config('services.service_fee.min', 0));
    }
}
