<?php

namespace App\Support;

use Illuminate\Support\Facades\Route;

/**
 * Texte de renonciation au droit de rétractation affiché au paiement.
 *
 * Toute modification du texte doit changer VERSION : la version acceptée est
 * enregistrée avec la date, pour prouver ce que l'acheteur a réellement lu.
 */
final class WithdrawalWaiver
{
    public const VERSION = '2026-11-28';

    public const TEXT = 'Je demande la livraison immédiate de mes clés et je renonce à mon droit de rétractation de 14 jours. La garantie ggdeals reste valable.';

    /**
     * Le lien « Ce qui est couvert » n'existe que lorsque la page Garantie
     * (MVP-05) est livrée : la route `warranty` est alors enregistrée.
     *
     * @return array{text: string, version: string, warranty_url: string|null}
     */
    public static function payload(): array
    {
        return [
            'text' => self::TEXT,
            'version' => self::VERSION,
            'warranty_url' => Route::has('warranty') ? route('warranty') : null,
        ];
    }
}
