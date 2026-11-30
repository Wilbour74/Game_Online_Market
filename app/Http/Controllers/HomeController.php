<?php

namespace App\Http\Controllers;

use App\Enums\Launcher;
use App\Models\Games;
use App\Models\GamesKeys;
use App\Models\GameType;
use App\Services\ServiceFee;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Inertia\Inertia;
use Inertia\Response;

class HomeController extends Controller
{
    /** « À la une » + « Meilleures offres du moment ». */
    private const DEALS = 8;

    private const GENRES = 8;

    private const DICE = 5;

    public function __invoke(): Response
    {
        // Une seule requête : les jeux en vente dont une offre bat le prix
        // officiel, du plus réduit au moins réduit. Mêmes définitions que le catalogue.
        $discounted = Games::query()
            ->joinSub(GamesKeys::offersByGame(), 'offers', 'offers.game_id', '=', 'games.id')
            ->select('games.*')
            ->addSelect('offers.lowest_key_price', 'offers.available_keys_count')
            ->discounted()
            ->with('types')
            ->orderByRaw('(games.initial_price - offers.lowest_key_price) / games.initial_price desc')
            ->orderBy('games.id')
            ->limit(self::DEALS + 1)
            ->get();

        $this->withLaunchers($discounted);

        $cards = $discounted->map(fn (Games $game): array => $this->card($game))->values();

        return Inertia::render('Welcome', [
            'featured' => $cards->first(),
            'deals' => $cards->slice(1)->values(),
            'genres' => GameType::query()
                ->whereHas('games', fn (Builder $games) => $games->whereHas('keys', fn (Builder $keys) => $keys->onSale()))
                ->orderBy('name')
                ->limit(self::GENRES)
                ->get(['slug', 'name']),
            'dice' => $this->dice(),
            'service_fee_enabled' => ServiceFee::enabled(),
            // À passer à true quand la recherche IA sera fusionnée.
            'ai_search_enabled' => false,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function card(Games $game): array
    {
        return [
            'id' => $game->id,
            'name' => $game->name,
            'image' => $game->image,
            'initial_price' => $game->initial_price === null ? null : (float) $game->initial_price,
            'lowest_key_price' => (float) $game->lowest_key_price,
            'available_keys_count' => (int) $game->available_keys_count,
            'types' => $game->types->map(fn (GameType $type): array => ['name' => $type->name])->values(),
            'launchers' => $game->getAttribute('launchers'),
        ];
    }

    /**
     * Launchers des offres en vente de chaque jeu, en une requête.
     *
     * @param  Collection<int, Games>  $games
     */
    private function withLaunchers(Collection $games): void
    {
        if ($games->isEmpty()) {
            return;
        }

        $byGame = GamesKeys::query()
            ->onSale()
            ->whereIn('game_id', $games->modelKeys())
            ->distinct()
            ->toBase()
            ->get(['game_id', 'launcher'])
            ->groupBy('game_id');

        $games->each(fn (Games $game) => $game->setAttribute('launchers', array_map(
            fn (Launcher $launcher): array => $launcher->toOption(),
            Launcher::sorted($byGame->get($game->id, collect())->pluck('launcher')),
        )));
    }

    /**
     * Jaquettes du bloc « Lance le dé » : jeux en vente, au hasard.
     *
     * @return list<array{id: int, name: string, image: ?string}>
     */
    private function dice(): array
    {
        return Games::query()
            ->joinSub(GamesKeys::offersByGame(), 'offers', 'offers.game_id', '=', 'games.id')
            ->inRandomOrder()
            ->limit(self::DICE)
            ->get(['games.id', 'games.name', 'games.image'])
            ->map(fn (Games $game): array => [
                'id' => $game->id,
                'name' => $game->name,
                'image' => $game->image,
            ])
            ->all();
    }
}
