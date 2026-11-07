<?php

namespace Tests\Support;

use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

/**
 * Réponses simulées de RAWG, Steam et CheapShark pour la seed. Aucun appel ne
 * sort du test : une requête non simulée lève une exception, et les attentes
 * imposées entre deux appels sont enregistrées au lieu d'être subies.
 */
trait FakesSeedApis
{
    private const GENRES = ['Action', 'Adventure', 'RPG', 'Strategy', 'Shooter', 'Puzzle', 'Racing', 'Sports', 'Indie', 'Simulation'];

    private const PAGE_SIZE = 10;

    /**
     * Lu à chaque requête : un test peut faire varier les prix entre deux seeds.
     */
    protected float $cheapSharkPriceFactor = 1.0;

    /**
     * @param  array<string, mixed>  $responses  réponses qui remplacent celles par défaut, par motif d'URL
     */
    protected function fakeSeedApis(int $games = 16, int $genres = 8, array $responses = []): void
    {
        $this->freezeSeedClock('2026-11-04 12:00:00');
        config(['services.rawg.api_key' => 'test-key']);
        Sleep::fake();
        Http::preventStrayRequests();

        Http::fake($responses + [
            'api.rawg.io/api/games*' => fn (Request $request) => $this->rawgPage((int) $request['page'], $games, $genres),
            'store.steampowered.com/api/storesearch/*' => fn (Request $request) => Http::response([
                'items' => $this->steamItems((string) $request['term']),
            ]),
            'www.cheapshark.com/api/1.0/games*' => fn (Request $request) => Http::response(
                $this->cheapSharkGames((int) $request['steamAppID']),
            ),
        ]);
    }

    /**
     * Les dates de la seed dépendent de l'heure : sans horloge figée, un test
     * lancé vers minuit verrait les commandes du jour changer de jour.
     */
    protected function freezeSeedClock(string $now): void
    {
        Carbon::setTestNow($now);
        CarbonImmutable::setTestNow($now);

        $this->beforeApplicationDestroyed(function (): void {
            Carbon::setTestNow();
            CarbonImmutable::setTestNow();
        });
    }

    /**
     * Jeu n : genre principal n modulo $genres, plus un second genre. La première
     * page contient aussi un jeu gratuit et un jeu absent de Steam, que l'import
     * doit écarter.
     */
    private function rawgPage(int $page, int $games, int $genres)
    {
        $results = [];
        for ($number = ($page - 1) * self::PAGE_SIZE + 1; $number <= min($games, $page * self::PAGE_SIZE); $number++) {
            $results[] = [
                'id' => 1000 + $number,
                'name' => "Jeu démo {$number}",
                'background_image' => "https://media.rawg.io/media/games/{$number}.jpg",
                'genres' => [
                    ['name' => self::GENRES[($number - 1) % $genres], 'slug' => strtolower(self::GENRES[($number - 1) % $genres])],
                    ['name' => self::GENRES[$number % $genres], 'slug' => strtolower(self::GENRES[$number % $genres])],
                ],
            ];
        }

        if ($page === 1) {
            $results[] = ['id' => 1, 'name' => 'Jeu gratuit', 'genres' => [], 'tags' => [['slug' => 'free-to-play']]];
            $results[] = ['id' => 2, 'name' => 'Introuvable sur Steam', 'genres' => []];
        }

        return Http::response([
            'next' => $page * self::PAGE_SIZE < $games ? 'https://api.rawg.io/api/games?page='.($page + 1) : null,
            'results' => $results,
        ]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function steamItems(string $term): array
    {
        if (preg_match('/^Jeu démo (\d+)$/u', $term, $matches) !== 1) {
            return [];
        }

        return [['type' => 'app', 'name' => $term, 'id' => $this->steamIdOf((int) $matches[1])]];
    }

    protected function steamIdOf(int $number): int
    {
        return 5000 + $number;
    }

    /**
     * Un jeu sur quatre n'a pas de prix sur CheapShark.
     *
     * @return list<array<string, string>>
     */
    private function cheapSharkGames(int $steamAppId): array
    {
        if ($steamAppId % 4 === 0) {
            return [];
        }

        return [[
            'gameID' => (string) $steamAppId,
            'steamAppID' => (string) $steamAppId,
            'cheapest' => (string) $this->cheapSharkPrice($steamAppId),
        ]];
    }

    protected function cheapSharkPrice(int $steamAppId): float
    {
        return round((4.99 + ($steamAppId % 10) * 3) * $this->cheapSharkPriceFactor, 2);
    }
}
