<?php

namespace App\Services;

use App\Models\User;

/**
 * Nom du vendeur tel qu'on l'affiche à l'acheteur (fiche d'un signalement,
 * litiges, commande). Seul endroit à changer pour passer au pseudo public.
 */
class SellerLabel
{
    public const STOCK = 'ggdeals';

    public static function for(?User $seller): string
    {
        return $seller?->name ?? self::STOCK;
    }
}
