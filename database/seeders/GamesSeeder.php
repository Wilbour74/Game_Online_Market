<?php

namespace Database\Seeders;

use App\Events\RawgImportPageProcessed;
use App\Exceptions\ExternalServiceUnavailable;
use App\Jobs\ImportGamesJob;
use App\Models\Games;
use Carbon\CarbonInterface;
use Database\Seeders\Concerns\SeedsDemoData;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use RuntimeException;

/**
 * Catalogue de la seed : de vrais jeux RAWG, validés sur Steam, importés par la
 * même chaîne que `games:import`.
 */
class GamesSeeder extends Seeder
{
    use SeedsDemoData;

    /**
     * En dessous, les commandes, les statistiques et les camemberts de la démo
     * ne seraient pas représentatifs.
     */
    public const MIN_GAMES = 12;

    public const MIN_GENRES = 6;

    /**
     * Identifiants des jeux importés par le dernier passage de la seed : les clés
     * et les commandes portent sur eux seuls, même si la base contient un
     * catalogue plus large ou si un autre import a eu lieu depuis.
     */
    private const CATALOGUE_CACHE_KEY = 'seed:rawg-game-ids';

    public function run(): void
    {
        $this->ensureDemoEnvironment();
        $limit = self::limit();

        $apiKey = config('services.rawg.api_key');
        if (! is_string($apiKey) || trim($apiKey) === '') {
            throw new RuntimeException(
                'Seed interrompue avant toute écriture : RAWG_API_KEY est absente ou vide. '
                .'Crée une clé gratuite sur https://rawg.io/apidocs, renseigne-la dans .env, '
                .'lance php artisan config:clear puis relance php artisan db:seed.',
            );
        }

        $startedAt = microtime(true);
        // upsert() pose updated_at à la seconde : les jeux touchés par cet import
        // sont ceux mis à jour depuis le début de la seconde courante.
        $importStartedAt = now()->startOfSecond();
        $this->info("Catalogue : import RAWG de {$limit} jeux au plus, chacun vérifié sur Steam…");

        // Aucun autre écouteur de cet événement : il est retiré à la fin pour
        // ne pas répéter la progression si la seed est relancée dans le même processus.
        Event::listen(RawgImportPageProcessed::class, fn (RawgImportPageProcessed $event) => $this->command?->line(sprintf(
            '  Page RAWG %d : %d jeux retenus, %d/%d au total.',
            $event->page,
            $event->pageImported,
            $event->totalImported,
            $event->limit,
        )));

        try {
            ImportGamesJob::runInline($limit);
        } catch (ExternalServiceUnavailable $exception) {
            throw $this->serviceDown($exception);
        } finally {
            Event::forget(RawgImportPageProcessed::class);
        }

        $gameIds = $this->importedSince($importStartedAt);
        $genreCount = DB::table('game_game_type')->whereIn('game_id', $gameIds)->distinct()->count('game_type_id');

        if (count($gameIds) < self::MIN_GAMES) {
            throw new RuntimeException(sprintf(
                "Seed interrompue : l'import RAWG n'a donné que %d jeux avec un Steam AppID, il en faut au moins %d. "
                .'Les comptes et commandes ne seraient pas représentatifs. Augmente RAWG_SEED_LIMIT ou relance plus tard.',
                count($gameIds),
                self::MIN_GAMES,
            ));
        }

        if ($genreCount < self::MIN_GENRES) {
            throw new RuntimeException(sprintf(
                'Seed interrompue : les jeux importés ne couvrent que %d genres, il en faut au moins %d. '
                .'Les statistiques par genre ne seraient pas représentatives. Augmente RAWG_SEED_LIMIT.',
                $genreCount,
                self::MIN_GENRES,
            ));
        }

        Cache::forever(self::CATALOGUE_CACHE_KEY, $gameIds);

        $this->info(sprintf(
            'Catalogue : %d jeux importés, %d genres, en %s.',
            count($gameIds),
            $genreCount,
            $this->elapsedSince($startedAt),
        ));
    }

    /**
     * Jeux importés par le dernier passage de GamesSeeder. Vide si le catalogue
     * de la seed n'a jamais été importé, ou si le cache a été vidé depuis.
     *
     * @return Collection<int, Games>
     */
    public static function catalogue(): Collection
    {
        return Games::query()
            ->with('types:id')
            ->whereKey(Cache::get(self::CATALOGUE_CACHE_KEY, []))
            ->whereNotNull('steam_id')
            ->orderBy('id')
            ->get();
    }

    public static function limit(): int
    {
        $limit = (int) config('services.rawg.seed_limit', 50);

        if ($limit < self::MIN_GAMES) {
            throw new RuntimeException(sprintf(
                "Seed interrompue avant toute écriture : RAWG_SEED_LIMIT doit être un entier d'au moins %d (valeur lue : %d).",
                self::MIN_GAMES,
                $limit,
            ));
        }

        return $limit;
    }

    /**
     * @return list<int>
     */
    private function importedSince(CarbonInterface $startedAt): array
    {
        return Games::query()
            ->where('licence', 'like', 'RAWG-%')
            ->whereNotNull('steam_id')
            ->where('updated_at', '>=', $startedAt)
            ->pluck('id')
            ->all();
    }
}
