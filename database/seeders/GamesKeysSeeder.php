<?php

namespace Database\Seeders;

use App\Enums\GameKeyStatus;
use App\Exceptions\ExternalServiceRateLimited;
use App\Exceptions\ExternalServiceUnavailable;
use App\Jobs\GenerateGameKeysJob;
use App\Models\Games;
use App\Models\GamesKeys;
use Database\Seeders\Concerns\SeedsDemoData;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Stock ggdeals de la seed (clés sans vendeur), chiffré par CheapShark avec le
 * même job que `games:generate-keys`. Les offres des vendeurs sont créées avec
 * leurs comptes, dans DemoDataSeeder.
 *
 * Si CheapShark limite encore les requêtes (HTTP 429) après plusieurs essais
 * espacés, la seed ne s'arrête pas : ce jeu et les suivants reçoivent un prix
 * de repli plausible, et la console le signale.
 */
class GamesKeysSeeder extends Seeder
{
    use SeedsDemoData;

    public function run(): void
    {
        $this->ensureDemoEnvironment();

        $games = GamesSeeder::catalogue();
        if ($games->isEmpty()) {
            throw new RuntimeException(
                'Seed interrompue : aucun catalogue de seed connu. La liste des jeux de la seed est gardée dans le cache : si les jeux sont en base, un php artisan cache:clear l’a effacée. Relance php artisan db:seed (ou --class=GamesSeeder).',
            );
        }

        $delay = (int) config('services.cheapshark.request_delay_ms', 1100);
        $this->info(sprintf(
            'Stock ggdeals : %d jeux à chiffrer sur CheapShark, une requête toutes les %d ms (environ %s).',
            $games->count(),
            $delay,
            $this->duration($games->count() * $delay / 1000),
        ));

        $startedAt = microtime(true);
        $bar = $this->command?->getOutput()->createProgressBar($games->count());

        $fallbackGames = 0;

        try {
            foreach ($games as $game) {
                if ($fallbackGames > 0) {
                    $this->fallbackStock($game);
                    $fallbackGames++;
                    $bar?->advance();

                    continue;
                }

                try {
                    // handle() appelé ici, sans worker : un job resté en file garde
                    // son verrou ShouldBeUnique (jusqu'à 24 h) sans faire sauter le
                    // jeu, et ce verrou n'est pas relâché comme le ferait dispatchSync.
                    app()->call([new GenerateGameKeysJob($game->id), 'handle']);
                } catch (ExternalServiceRateLimited $exception) {
                    $this->command?->newLine();
                    $this->warn($exception->getMessage().' Prix de repli pour ce jeu et les suivants, sans nouvel appel à CheapShark.');
                    $this->fallbackStock($game);
                    $fallbackGames++;
                }

                $bar?->advance();
            }
        } catch (ExternalServiceUnavailable $exception) {
            $this->command?->newLine();

            throw $this->serviceDown($exception);
        }

        $bar?->finish();
        $this->command?->newLine();

        $stock = GamesKeys::query()
            ->whereNull('user_id')
            ->where('status', GameKeyStatus::AVAILABLE)
            ->whereIn('game_id', $games->modelKeys());
        $pricedGames = (clone $stock)->distinct()->count('game_id');

        if ($pricedGames === 0) {
            throw new RuntimeException(sprintf(
                "Seed interrompue : CheapShark n'a de prix pour aucun des %d jeux importés. "
                .'Sans stock ggdeals, les commandes de démonstration ne seraient pas représentatives. Augmente RAWG_SEED_LIMIT ou relance plus tard.',
                $games->count(),
            ));
        }

        $this->info(sprintf(
            'Stock ggdeals : %d clés disponibles sur %d jeux (%d sans prix CheapShark, donc sans stock), en %s.',
            $stock->count(),
            $pricedGames,
            $games->count() - $pricedGames,
            $this->elapsedSince($startedAt),
        ));
        if ($fallbackGames > 0) {
            $this->warn(sprintf(
                '%d jeux ont un prix de repli : CheapShark limitait les requêtes. Relance php artisan db:seed --class=GamesKeysSeeder plus tard pour reprendre les vrais prix.',
                $fallbackGames,
            ));
        }
        $this->warn('Les codes générés sont fictifs : ils n’activent aucun jeu.');
    }

    /**
     * Stock d'un jeu sans prix CheapShark : son prix connu s'il en a un, sinon
     * un prix plausible entre 4,99 € et 59,99 €, toujours le même pour ce jeu.
     */
    private function fallbackStock(Games $game): void
    {
        $price = (float) $game->initial_price > 0
            ? (float) $game->initial_price
            : 4.99 + (crc32((string) $game->id) % 56);

        GenerateGameKeysJob::stock($game, round($price, 2));
    }
}
