<?php

namespace App\Services;

use App\Enums\KeyReportStatus;
use App\Models\Order;
use App\Models\SellerRating;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Qui peut noter qui, et quand. La note s'ouvre 2 jours après le paiement, le
 * temps d'activer la clé, et reste modifiable 30 jours.
 */
class SellerRatingService
{
    public const OPENS_AFTER_DAYS = 2;

    public const EDITABLE_DAYS = 30;

    /**
     * Vendeurs d'une commande, sans doublon. Le stock ggdeals n'a pas de vendeur
     * et ne se note pas, et un vendeur n'est jamais noté sur sa propre commande :
     * sinon il achèterait ses clés pour se mettre cinq étoiles. Un vendeur dont
     * toutes les clés de la commande ont été remboursées, ou dont le compte est
     * anonymisé, ne se note plus non plus.
     *
     * @return Collection<int, int>
     */
    public function sellerIds(Order $order): Collection
    {
        return $order->gameKeys()
            ->whereNotNull('game_key.user_id')
            ->where('game_key.user_id', '!=', $order->user_id)
            ->whereHas('user', fn ($seller) => $seller->whereNull('anonymized_at'))
            ->whereDoesntHave('keyReports', fn ($report) => $report
                ->where('order_id', $order->id)
                ->where('status', KeyReportStatus::REFUNDED))
            ->distinct()
            ->pluck('game_key.user_id')
            ->map(fn ($id): int => (int) $id)
            ->values();
    }

    /**
     * Ouverture et fermeture de la note, ou null tant que la commande n'est pas payée.
     *
     * @return array{opens_at: CarbonImmutable, closes_at: CarbonImmutable}|null
     */
    public function window(Order $order): ?array
    {
        if (! $order->isPaid() || $order->paid_at === null) {
            return null;
        }

        // La fermeture se compte depuis l'ouverture (paiement + 2 j), pas depuis le
        // paiement : l'acheteur garde donc les 30 jours promis pour noter et
        // modifier sa note, même s'il attend la fin du délai d'activation. La
        // fenêtre complète va de paiement + 2 j à paiement + 32 j.
        $opensAt = CarbonImmutable::instance($order->paid_at)->addDays(self::OPENS_AFTER_DAYS);

        return ['opens_at' => $opensAt, 'closes_at' => $opensAt->addDays(self::EDITABLE_DAYS)];
    }

    /**
     * Crée ou modifie la note de l'acheteur : une par commande et par vendeur,
     * garantie par l'unicité de la table, y compris sous requêtes simultanées.
     *
     * @throws ValidationException hors de la période de notation
     */
    public function rate(Order $order, User $seller, int $rating, ?string $comment): SellerRating
    {
        $this->ensureOpen($order);

        SellerRating::query()->upsert(
            [[
                'order_id' => $order->id,
                'seller_id' => $seller->id,
                'buyer_id' => $order->user_id,
                'rating' => $rating,
                'comment' => $comment,
                'created_at' => now(),
                'updated_at' => now(),
            ]],
            ['order_id', 'seller_id'],
            ['rating', 'comment', 'updated_at'],
        );

        return SellerRating::query()->where('order_id', $order->id)->where('seller_id', $seller->id)->firstOrFail();
    }

    /**
     * @throws ValidationException
     */
    private function ensureOpen(Order $order): void
    {
        $window = $this->window($order);

        if ($window === null) {
            throw ValidationException::withMessages(['rating' => 'Tu pourras noter le vendeur une fois la commande payée.']);
        }

        if (now()->lt($window['opens_at'])) {
            throw ValidationException::withMessages([
                'rating' => 'Tu pourras noter ce vendeur à partir du '.$this->day($window['opens_at']).', le temps d’activer ta clé.',
            ]);
        }

        if (now()->gt($window['closes_at'])) {
            throw ValidationException::withMessages([
                'rating' => 'La période de notation s’est terminée le '.$this->day($window['closes_at']).'.',
            ]);
        }
    }

    private function day(CarbonImmutable $date): string
    {
        return $date->locale('fr')->isoFormat('D MMMM YYYY');
    }
}
