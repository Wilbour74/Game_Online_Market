<?php

namespace App\Http\Controllers;

use App\Http\Requests\CatalogRequest;
use App\Models\Games;
use App\Models\GamesKeys;
use App\Models\GameType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class GamesController extends Controller
{
    private const PER_PAGE = 12;

    /** Réduction relative, nulle sans prix CheapShark ou sans offre. */
    private const DISCOUNT_SQL = '(games.initial_price - offers.lowest_key_price) / NULLIF(games.initial_price, 0)';

    public function index(CatalogRequest $request): Response
    {
        $filters = $request->filters();

        $games = $this->catalog()
            ->with('types')
            ->when($filters['search'], fn (Builder $query, string $search) => $query
                ->whereContains('games.name', $search))
            ->when($filters['genres'], fn (Builder $query, array $genres) => $query
                ->whereHas('types', fn (Builder $types) => $types->whereIn('slug', $genres)))
            // Les bornes sont converties en décimal : SQLite compare sinon un
            // nombre au texte lié par PDO, et tout nombre y est « plus petit ».
            ->when($filters['price_min'] !== null, fn (Builder $query) => $query
                ->whereRaw('offers.lowest_key_price >= CAST(? AS DECIMAL(10, 2))', [$filters['price_min']]))
            ->when($filters['price_max'] !== null, fn (Builder $query) => $query
                ->whereRaw('offers.lowest_key_price <= CAST(? AS DECIMAL(10, 2))', [$filters['price_max']]))
            ->when($filters['in_stock'], fn (Builder $query) => $query
                ->where('offers.available_keys_count', '>', 0))
            ->when($filters['discounted'], fn (Builder $query) => $query
                ->whereColumn('offers.lowest_key_price', '<', 'games.initial_price'))
            ->tap(fn (Builder $query) => $this->sort($query, $filters['sort']))
            // Au-delà de la dernière page : page vide, comme `paginate` par défaut.
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return Inertia::render('Games/Index', [
            'games' => $games,
            'filters' => $filters,
            'genres' => GameType::query()
                ->whereHas('games')
                ->orderBy('name')
                ->get(['slug', 'name']),
            'can_filter_discount' => Games::query()->whereNotNull('initial_price')->exists(),
            'price_bounds' => $this->priceBounds(),
        ]);
    }

    /**
     * Les jeux avec leurs offres en vente : nombre de clés et prix payé le plus
     * bas. Une seule agrégation, jointe, sert à l'affichage, aux filtres et aux
     * tris. Un jeu sans offre garde un prix nul.
     *
     * @return Builder<Games>
     */
    private function catalog(): Builder
    {
        return Games::query()
            ->leftJoinSub($this->offers(), 'offers', 'offers.game_id', '=', 'games.id')
            ->select('games.*')
            ->selectRaw('COALESCE(offers.available_keys_count, 0) as available_keys_count')
            ->addSelect('offers.lowest_key_price');
    }

    /**
     * @return Builder<GamesKeys>
     */
    private function offers(): Builder
    {
        return GamesKeys::query()
            ->onSale()
            ->select('game_id')
            ->selectRaw('COUNT(*) as available_keys_count')
            ->selectRaw('MIN('.GamesKeys::paidPriceSql().') as lowest_key_price')
            ->groupBy('game_id');
    }

    /**
     * Chaque tri finit par l'`id`, pour un ordre stable d'une page à l'autre.
     * Les valeurs nulles (sans offre, sans réduction calculable) sont rangées
     * en dernier explicitement : SQLite et MySQL ne les placent pas pareil.
     */
    private function sort(Builder $query, ?string $sort): void
    {
        match ($sort) {
            'name_asc' => $query->orderBy('games.name')->orderBy('games.id'),
            'name_desc' => $query->orderByDesc('games.name')->orderBy('games.id'),
            'price_asc' => $this->nullsLast($query, 'offers.lowest_key_price', 'asc'),
            'price_desc' => $this->nullsLast($query, 'offers.lowest_key_price', 'desc'),
            'discount_desc' => $this->nullsLast($query, self::DISCOUNT_SQL, 'desc'),
            'newest' => $query->orderByDesc('games.created_at')->orderByDesc('games.id'),
            default => $query->orderBy('games.id'),
        };
    }

    private function nullsLast(Builder $query, string $expression, string $direction): void
    {
        $query->orderByRaw("CASE WHEN {$expression} IS NULL THEN 1 ELSE 0 END")
            ->orderByRaw("{$expression} {$direction}")
            ->orderBy('games.id');
    }

    /**
     * Prix le plus bas et le plus haut parmi les jeux en vente, pour guider la
     * saisie : ce sont les bornes utiles au filtre sur le prix le plus bas.
     *
     * @return array{min: ?float, max: ?float}
     */
    private function priceBounds(): array
    {
        $bounds = DB::query()
            ->fromSub($this->offers(), 'offers')
            ->selectRaw('MIN(lowest_key_price) as min_price, MAX(lowest_key_price) as max_price')
            ->first();

        return [
            'min' => $bounds?->min_price === null ? null : (float) $bounds->min_price,
            'max' => $bounds?->max_price === null ? null : (float) $bounds->max_price,
        ];
    }
}
