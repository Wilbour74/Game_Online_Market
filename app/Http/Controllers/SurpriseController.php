<?php

namespace App\Http\Controllers;

use App\Enums\Launcher;
use App\Http\Requests\SurpriseRequest;
use App\Models\Games;
use App\Models\GamesKeys;
use App\Models\GameType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SurpriseController extends Controller
{
    /** Clé de session : les jeux déjà tirés. */
    public const SEEN_KEY = 'surprise.seen';

    /** Jaquettes proposées à l'animation de la page. */
    private const REEL_SIZE = 10;

    public function index(): Response
    {
        return Inertia::render('Surprise/Index', [
            'genres' => GameType::query()
                ->whereHas('games')
                ->orderBy('name')
                ->get(['slug', 'name']),
            'budgets' => SurpriseRequest::BUDGETS,
            'launchers' => Launcher::options(),
            'can_filter_discount' => Games::query()->whereNotNull('initial_price')->exists(),
            'reel' => $this->reel(),
        ]);
    }

    public function draw(SurpriseRequest $request): JsonResponse
    {
        $filters = $request->filters();
        $seen = $this->seen($request);
        $reset = false;

        $game = $this->candidates($filters)
            ->whereNotIn('games.id', $seen)
            ->inRandomOrder()
            ->first();

        // Tout ce qui correspond a déjà été tiré : la liste repart de zéro, pour
        // ces jeux seulement. Ceux vus sous d'autres filtres restent exclus.
        if ($game === null && $seen !== []) {
            $game = $this->candidates($filters)->inRandomOrder()->first();

            if ($game !== null) {
                $matching = $this->candidates($filters)->whereIn('games.id', $seen)->pluck('games.id')->all();
                $seen = array_values(array_diff($seen, $matching));
                $reset = true;
            }
        }

        if ($game === null) {
            return response()->json([
                'game' => null,
                'reset' => false,
                'message' => 'Aucun jeu ne correspond, élargis tes filtres.',
            ]);
        }

        $request->session()->put(self::SEEN_KEY, [...$seen, $game->id]);

        return response()->json([
            'game' => $this->payload($game, $filters['launcher']),
            'reset' => $reset,
            'message' => $reset ? 'Tu as tout vu ! On repart de zéro.' : null,
        ]);
    }

    /**
     * Jeux en vente qui respectent les filtres, avec leur prix payé le plus bas :
     * mêmes définitions que le catalogue. Avec un launcher, seules ses offres
     * comptent, pour le budget comme pour la promotion.
     *
     * @param  array{genre: ?string, budget: ?int, launcher: ?string, discounted: bool}  $filters
     * @return Builder<Games>
     */
    private function candidates(array $filters): Builder
    {
        return Games::query()
            ->joinSub(GamesKeys::offersByGame($filters['launcher'] ? [$filters['launcher']] : []), 'offers', 'offers.game_id', '=', 'games.id')
            ->select('games.*')
            ->addSelect('offers.lowest_key_price', 'offers.available_keys_count')
            ->with('types')
            ->when($filters['genre'], fn (Builder $query, string $genre) => $query->ofGenres([$genre]))
            ->when($filters['budget'], fn (Builder $query, int $budget) => $query->lowestPriceAtMost($budget))
            ->when($filters['discounted'], fn (Builder $query) => $query->discounted());
    }

    /**
     * @return list<int>
     */
    private function seen(Request $request): array
    {
        $seen = $request->session()->get(self::SEEN_KEY, []);

        return is_array($seen) ? array_values(array_filter($seen, 'is_int')) : [];
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Games $game, ?string $launcher): array
    {
        // La meilleure offre est celle du launcher choisi : « Ajouter au panier »
        // ne doit pas viser un autre launcher que celui qui a été demandé.
        $offer = $game->keys()
            ->cheapestOffers($launcher ? [$launcher] : [])
            ->first(['game_key.id', 'game_key.launcher']);

        return [
            'id' => $game->id,
            'name' => $game->name,
            'image' => $game->image,
            'types' => $game->types->map(fn (GameType $type): array => ['name' => $type->name])->values(),
            'initial_price' => $game->initial_price === null ? null : (float) $game->initial_price,
            'lowest_key_price' => (float) $game->lowest_key_price,
            'available_keys_count' => (int) $game->available_keys_count,
            'offer_id' => $offer?->id,
            'launcher_label' => $offer?->launcher->label(),
            'url' => route('games.show', $game, false),
        ];
    }

    /**
     * @return list<array{id: int, name: string, image: ?string}>
     */
    private function reel(): array
    {
        return Games::query()
            ->joinSub(GamesKeys::offersByGame(), 'offers', 'offers.game_id', '=', 'games.id')
            ->whereNotNull('games.image')
            ->inRandomOrder()
            ->limit(self::REEL_SIZE)
            ->get(['games.id', 'games.name', 'games.image'])
            ->map(fn (Games $game): array => [
                'id' => $game->id,
                'name' => $game->name,
                'image' => $game->image,
            ])
            ->all();
    }
}
