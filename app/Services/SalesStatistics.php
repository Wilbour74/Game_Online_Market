<?php

namespace App\Services;

use App\Enums\GameKeyStatus;
use App\Enums\KeyReportStatus;
use App\Enums\StatusEnum;
use App\Enums\UserRole;
use App\Models\GamesKeys;
use App\Models\Order;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Agrégats des pages statistiques. Une vente est une ligne de `products_orders`
 * d'une commande payée dont `paid_at` est dans la période, hors clé remboursée.
 */
class SalesStatistics
{
    public function __construct(private readonly DisputeService $disputes) {}

    private const TOP_LIMIT = 5;

    private const GENRE_LIMIT = 5;

    private const OTHER_GENRES = 'Autres';

    /**
     * @return array<string, mixed>
     */
    public function forSeller(User $seller, int $period): array
    {
        $sales = fn (): Builder => $this->sales($period)->where('game_key.user_id', $seller->id);

        $totals = $sales()
            ->selectRaw('COALESCE(SUM(products_orders.unit_price), 0) as revenue')
            ->selectRaw('COUNT(*) as units_sold')
            ->selectRaw('COUNT(DISTINCT products_orders.order_id) as orders_count')
            ->first();

        $revenue = round((float) $totals->revenue, 2);
        $ordersCount = (int) $totals->orders_count;

        return [
            'period' => $period,
            'has_sales' => $totals->units_sold > 0,
            'summary' => [
                'revenue' => $revenue,
                'keys_sold' => (int) $totals->units_sold,
                'keys_available' => $seller->gameKeys()->where('status', GameKeyStatus::AVAILABLE)->count(),
                'average_basket' => $ordersCount > 0 ? round($revenue / $ordersCount, 2) : 0,
            ],
            'revenue_series' => $this->dailySeries($sales(), $period),
            'keys_by_status' => $this->keysByStatus($seller),
            'top_games' => $this->topGames($sales()),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function forAdmin(int $period): array
    {
        $totals = $this->sales($period)
            ->selectRaw('COALESCE(SUM(products_orders.unit_price), 0) as revenue')
            ->selectRaw('COUNT(*) as units_sold')
            ->first();

        $volume = round((float) $totals->revenue, 2);
        $ordersByStatus = Order::query()
            ->where('created_at', '>=', $this->periodStart($period))
            ->where('created_at', '<=', $this->periodEnd())
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->toBase()
            ->pluck('total', 'status');

        return [
            'period' => $period,
            'has_sales' => $totals->units_sold > 0,
            'summary' => [
                'sales_volume' => $volume,
                'service_fees' => $this->serviceFees($period),
                'orders_count' => (int) $ordersByStatus->sum(),
                'users_count' => User::query()->notAnonymized()->count(),
                'sellers_count' => User::query()->notAnonymized()->where('role', UserRole::SELLER)->count(),
                'keys_available' => GamesKeys::query()->where('status', GameKeyStatus::AVAILABLE)->count(),
                'keys_sold' => GamesKeys::query()->countedAsSales()->count(),
            ],
            'sales_series' => $this->dailySeries($this->sales($period), $period),
            'orders_by_status' => collect(StatusEnum::cases())
                ->map(fn (StatusEnum $status): array => [
                    'status' => $status->value,
                    'count' => (int) ($ordersByStatus[$status->value] ?? 0),
                ])
                ->all(),
            'sales_by_genre' => $this->salesByGenre($period),
            'top_sellers' => $this->topSellers($period),
            'top_games' => $this->topGames($this->sales($period)),
        ];
    }

    /**
     * Frais de service encaissés sur les commandes payées de la période, moins
     * la part rendue avec les clés remboursées. Ils viennent de `orders`, pas de
     * `products_orders` : une jointure par ligne les compterait une fois par
     * clé. Ils ne font pas partie du volume de ventes, qui reste la somme des
     * `unit_price`.
     */
    private function serviceFees(int $period): float
    {
        $orders = Order::query()
            ->where('status', StatusEnum::PAID)
            ->where('paid_at', '>=', $this->periodStart($period))
            ->where('paid_at', '<=', $this->periodEnd());

        $collected = (float) (clone $orders)->sum('service_fee');
        $refundedCents = array_sum($this->disputes->refundedFeeCents($orders->pluck('id')->map(fn ($id): int => (int) $id)->all()));

        return round($collected - $refundedCents / 100, 2);
    }

    private function sales(int $period): Builder
    {
        return DB::table('products_orders')
            ->join('orders', 'orders.id', '=', 'products_orders.order_id')
            ->join('game_key', 'game_key.id', '=', 'products_orders.game_key_id')
            ->where('orders.status', StatusEnum::PAID->value)
            ->where('orders.paid_at', '>=', $this->periodStart($period))
            ->where('orders.paid_at', '<=', $this->periodEnd())
            // Une clé remboursée à la suite d'un litige n'est plus une vente.
            ->whereNotExists(fn (Builder $refunded) => $refunded
                ->select(DB::raw(1))
                ->from('key_reports')
                ->whereColumn('key_reports.game_key_id', 'game_key.id')
                ->where('key_reports.status', KeyReportStatus::REFUNDED->value));
    }

    private function periodStart(int $period): CarbonImmutable
    {
        return CarbonImmutable::now()->subDays($period - 1)->startOfDay();
    }

    private function periodEnd(): CarbonImmutable
    {
        return CarbonImmutable::now()->endOfDay();
    }

    /**
     * Un point par jour de la période, y compris les jours sans vente.
     *
     * @return list<array{date: string, revenue: float}>
     */
    private function dailySeries(Builder $sales, int $period): array
    {
        $revenueByDay = $sales
            ->selectRaw('DATE(orders.paid_at) as day, SUM(products_orders.unit_price) as revenue')
            ->groupByRaw('DATE(orders.paid_at)')
            ->pluck('revenue', 'day');

        $start = $this->periodStart($period);

        return collect(range(0, $period - 1))
            ->map(function (int $offset) use ($start, $revenueByDay): array {
                $date = $start->addDays($offset)->toDateString();

                return ['date' => $date, 'revenue' => round((float) ($revenueByDay[$date] ?? 0), 2)];
            })
            ->all();
    }

    /**
     * @return list<array{status: string, count: int}>
     */
    private function keysByStatus(User $seller): array
    {
        $counts = $seller->gameKeys()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->toBase()
            ->pluck('total', 'status');

        // Même règle que la tuile « Clés vendues » : une clé remboursée n'est plus une vente.
        $counts[GameKeyStatus::SOLD->value] = $seller->gameKeys()->countedAsSales()->count();

        return collect(GameKeyStatus::cases())
            ->map(fn (GameKeyStatus $status): array => [
                'status' => $status->value,
                'count' => (int) ($counts[$status->value] ?? 0),
            ])
            ->all();
    }

    /**
     * @return list<array{game_id: int, name: string, units_sold: int, revenue: float}>
     */
    private function topGames(Builder $sales): array
    {
        return $sales
            ->join('games', 'games.id', '=', 'game_key.game_id')
            ->select('games.id', 'games.name')
            ->selectRaw('COUNT(*) as units_sold, SUM(products_orders.unit_price) as revenue')
            ->groupBy('games.id', 'games.name')
            ->orderByDesc('units_sold')
            ->orderByDesc('revenue')
            ->orderBy('games.id')
            ->limit(self::TOP_LIMIT)
            ->get()
            ->map(fn (object $game): array => [
                'game_id' => (int) $game->id,
                'name' => $game->name,
                'units_sold' => (int) $game->units_sold,
                'revenue' => round((float) $game->revenue, 2),
            ])
            ->all();
    }

    /**
     * Le stock ggdeals n'a pas de vendeur : la jointure l'exclut.
     *
     * @return list<array{seller_id: int, name: string, units_sold: int, revenue: float}>
     */
    private function topSellers(int $period): array
    {
        return $this->sales($period)
            ->join('users', 'users.id', '=', 'game_key.user_id')
            ->select('users.id', 'users.name')
            ->selectRaw('COUNT(*) as units_sold, SUM(products_orders.unit_price) as revenue')
            ->groupBy('users.id', 'users.name')
            ->orderByDesc('revenue')
            ->orderByDesc('units_sold')
            ->orderBy('users.id')
            ->limit(self::TOP_LIMIT)
            ->get()
            ->map(fn (object $seller): array => [
                'seller_id' => (int) $seller->id,
                'name' => $seller->name,
                'units_sold' => (int) $seller->units_sold,
                'revenue' => round((float) $seller->revenue, 2),
            ])
            ->all();
    }

    /**
     * Chaque vente compte pour un seul genre, celui de plus petit `game_type_id`,
     * pour que la somme des parts soit égale au volume.
     *
     * @return list<array{name: string, revenue: float}>
     */
    private function salesByGenre(int $period): array
    {
        $primaryGenres = DB::table('game_game_type')
            ->select('game_id')
            ->selectRaw('MIN(game_type_id) as game_type_id')
            ->groupBy('game_id');

        $rows = $this->sales($period)
            ->leftJoinSub($primaryGenres, 'primary_genre', 'primary_genre.game_id', '=', 'game_key.game_id')
            ->leftJoin('game_types', 'game_types.id', '=', 'primary_genre.game_type_id')
            ->select('game_types.id', 'game_types.name')
            ->selectRaw('SUM(products_orders.unit_price) as revenue')
            ->groupBy('game_types.id', 'game_types.name')
            ->orderByDesc('revenue')
            ->orderBy('game_types.id')
            ->get();

        return $this->groupOtherGenres($rows);
    }

    /**
     * @param  Collection<int, object>  $rows
     * @return list<array{name: string, revenue: float}>
     */
    private function groupOtherGenres(Collection $rows): array
    {
        // Un genre nommé « Autres » rejoint la part du même nom plutôt que de la doubler.
        [$named, $unnamed] = $rows->partition(
            fn (object $row): bool => $row->id !== null && $row->name !== self::OTHER_GENRES,
        );

        $kept = $named->take(self::GENRE_LIMIT);
        $others = $named->skip(self::GENRE_LIMIT)->sum('revenue') + $unnamed->sum('revenue');

        $genres = $kept
            ->map(fn (object $row): array => ['name' => $row->name, 'revenue' => round((float) $row->revenue, 2)])
            ->values();

        if ($others > 0) {
            $genres->push(['name' => self::OTHER_GENRES, 'revenue' => round((float) $others, 2)]);
        }

        return $genres->all();
    }
}
