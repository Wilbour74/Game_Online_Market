<?php

namespace Database\Seeders;

use App\Exceptions\ExternalServiceUnavailable;
use App\Jobs\ImportGamesJob;
use App\Models\Games;
use Carbon\CarbonInterface;
use Database\Seeders\Concerns\SeedsDemoData;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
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

        try {
            // dispatchSync exécute l'import et ses pages suivantes dans ce
            // processus, sans worker ni verrou ShouldBeUnique.
            ImportGamesJob::dispatchSync($limit);
        } catch (ExternalServiceUnavailable $exception) {
            throw $this->serviceDown($exception);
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

        $this->info(sprintf(
            'Catalogue : %d jeux importés, %d genres, en %s.',
            count($gameIds),
            $genreCount,
            $this->elapsedSince($startedAt),
        ));
    }

    /**
     * Jeux de la seed : les derniers jeux RAWG mis à jour, donc ceux du dernier
     * import. Un catalogue plus large venu de `games:import` n'est ni chiffré
     * ni vendu en entier : la seed deviendrait très longue.
     *
     * @return Collection<int, Games>
     */
    public static function catalogue(): Collection
    {
        return Games::query()
            ->with('types:id')
            ->where('licence', 'like', 'RAWG-%')
            ->whereNotNull('steam_id')
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->limit(self::limit())
            ->get()
            ->sortBy('id')
            ->values();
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
