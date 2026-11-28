<?php

namespace App\Services;

use App\Enums\Launcher;
use App\Models\Games;
use App\Models\GamesKeys;
use App\Models\User;

/**
 * Prix suggéré à un vendeur pour un jeu sur un launcher. Les montants sont
 * comptés en centimes : aucun arrondi flottant sur un prix.
 */
class PriceSuggester
{
    public const FLOOR_CENTS = 50;

    public const UNDERCUT_CENTS = 1;

    /** Part du prix initial proposée quand personne ne vend ce jeu. */
    public const INITIAL_PRICE_PERCENT = 90;

    /**
     * Décision d'équipe : les offres du vendeur lui-même ne comptent pas.
     * Sous-coter sa propre offre n'aide pas à vendre, et suivre sa propre baisse
     * de prix ferait descendre la suggestion à chaque clé mise en vente. Seul
     * sur le jeu, il retombe donc sur 90 % du prix initial. La position
     * (`GamesKeys::positionsFor`) fait l'inverse : elle compte ses offres, car
     * elle dit où se trouve chaque clé face à toute l'offre en vente.
     *
     * `source` dit d'où vient le prix (`offer` ou `initial_price`), `reference`
     * le montant dont il part (offre la moins chère ou prix initial) et
     * `floored` si le plancher a relevé le résultat.
     *
     * @return array{price: float, source: string, reference: float, floored: bool}|null
     */
    public function suggest(Games $game, Launcher $launcher, User $seller): ?array
    {
        $lowest = $this->lowestOfferCents($game, $launcher, $seller);

        if ($lowest !== null) {
            return $this->result($lowest - self::UNDERCUT_CENTS, 'offer', $lowest);
        }

        if ($game->initial_price === null) {
            return null;
        }

        $initial = (int) round((float) $game->initial_price * 100);

        return $this->result((int) round($initial * self::INITIAL_PRICE_PERCENT / 100), 'initial_price', $initial);
    }

    /**
     * @return array{price: float, source: string, reference: float, floored: bool}
     */
    private function result(int $cents, string $source, int $referenceCents): array
    {
        return [
            'price' => max($cents, self::FLOOR_CENTS) / 100,
            'source' => $source,
            'reference' => $referenceCents / 100,
            'floored' => $cents < self::FLOOR_CENTS,
        ];
    }

    private function lowestOfferCents(Games $game, Launcher $launcher, User $seller): ?int
    {
        $lowest = GamesKeys::query()
            ->onSale()
            ->where('game_key.game_id', $game->id)
            ->where('game_key.launcher', $launcher)
            ->where(fn ($owner) => $owner
                ->whereNull('game_key.user_id')
                ->orWhere('game_key.user_id', '!=', $seller->id))
            ->selectRaw('MIN('.GamesKeys::paidPriceSql().') as lowest')
            ->value('lowest');

        return $lowest === null ? null : (int) round((float) $lowest * 100);
    }
}
