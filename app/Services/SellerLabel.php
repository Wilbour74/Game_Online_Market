<?php

namespace App\Services;

use App\Models\User;

/**
 * Nom du vendeur tel qu'on l'affiche à l'acheteur (fiche d'un signalement,
 * litiges, commande) : son pseudo ou sa raison sociale, jamais le nom du
 * compte. Sans vendeur, c'est le stock de la plateforme.
 */
class SellerLabel
{
    public const STOCK = 'ggdeals';

    public static function for(?User $seller): string
    {
        return $seller?->sellerPublicName() ?? self::STOCK;
    }
}
