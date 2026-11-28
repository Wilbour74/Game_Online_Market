<?php

namespace App\Services;

use App\Models\GamesKeys;
use App\Models\SellerRating;
use App\Models\User;

/**
 * Note moyenne et nombre de ventes des vendeurs, tels que les voit l'acheteur.
 */
class SellerReputation
{
    /** Sous ce nombre de notes, le vendeur est présenté comme nouveau. */
    public const MIN_RATINGS = 3;

    private const RECENT_COMMENTS = 5;

    private const ANONYMIZED_NAME = 'Utilisateur supprimé';

    /**
     * Une seule requête, quel que soit le nombre de vendeurs : les ventes et les
     * notes sont des sous-requêtes corrélées de la même lecture.
     *
     * @param  iterable<int|null>  $sellerIds  les valeurs nulles (stock ggdeals) sont ignorées
     * @return array<int, array{average: ?float, ratings_count: int, sales_count: int, is_new: bool}>
     */
    public function forSellers(iterable $sellerIds): array
    {
        $ids = collect($sellerIds)->filter()->unique()->values();

        if ($ids->isEmpty()) {
            return [];
        }

        return User::query()
            ->whereIn('users.id', $ids)
            ->select('users.id')
            ->selectSub(
                GamesKeys::query()->countedAsSales()->whereColumn('game_key.user_id', 'users.id')->selectRaw('COUNT(*)'),
                'sales_count',
            )
            ->selectSub(
                SellerRating::query()->whereColumn('seller_ratings.seller_id', 'users.id')->selectRaw('COUNT(*)'),
                'ratings_count',
            )
            ->selectSub(
                SellerRating::query()->whereColumn('seller_ratings.seller_id', 'users.id')->selectRaw('AVG(rating)'),
                'average',
            )
            ->toBase()
            ->get()
            ->mapWithKeys(fn (object $row): array => [(int) $row->id => $this->summary($row)])
            ->all();
    }

    /**
     * Réputation d'un vendeur avec ses derniers commentaires, pour son espace.
     *
     * @return array{average: ?float, ratings_count: int, sales_count: int, is_new: bool, min_ratings: int, comments: list<array<string, mixed>>}
     */
    public function forSellerSpace(User $seller): array
    {
        $summary = $this->forSellers([$seller->id])[$seller->id];

        $comments = SellerRating::query()
            ->where('seller_id', $seller->id)
            ->whereNotNull('comment')
            ->with('buyer:id,firstname,lastname,anonymized_at')
            ->latest()
            ->orderByDesc('id')
            ->limit(self::RECENT_COMMENTS)
            ->get()
            ->map(fn (SellerRating $rating): array => [
                'id' => $rating->id,
                'rating' => $rating->rating,
                'comment' => $rating->comment,
                'buyer' => $this->buyerName($rating->buyer),
                'created_at' => $rating->created_at?->toIso8601String(),
            ])
            ->all();

        return [...$summary, 'min_ratings' => self::MIN_RATINGS, 'comments' => $comments];
    }

    /**
     * Prénom et initiale du nom : assez pour se reconnaître, pas pour identifier.
     */
    private function buyerName(User $buyer): string
    {
        if ($buyer->isAnonymized()) {
            return self::ANONYMIZED_NAME;
        }

        $initial = mb_substr($buyer->lastname, 0, 1);

        return trim($buyer->firstname.($initial === '' ? '' : ' '.mb_strtoupper($initial).'.')) ?: 'Acheteur';
    }

    /**
     * @return array{average: ?float, ratings_count: int, sales_count: int, is_new: bool}
     */
    private function summary(object $row): array
    {
        $ratings = (int) $row->ratings_count;

        return [
            'average' => $ratings === 0 ? null : round((float) $row->average, 1),
            'ratings_count' => $ratings,
            'sales_count' => (int) $row->sales_count,
            'is_new' => $ratings < self::MIN_RATINGS,
        ];
    }
}
