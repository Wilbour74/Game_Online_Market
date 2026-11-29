<?php

namespace Tests\Feature;

use App\Enums\GameKeyStatus;
use App\Enums\StatusEnum;
use App\Enums\UserRole;
use App\Exceptions\ExternalServiceUnavailable;
use App\Jobs\GenerateGameKeysJob;
use App\Jobs\ImportGamesJob;
use App\Models\Games;
use App\Models\GamesKeys;
use App\Models\Order;
use App\Models\SellerProfile;
use App\Models\User;
use App\Services\CheapSharkPriceResolver;
use App\Services\RawgGameImporter;
use App\Services\SteamAppIdResolver;
use App\Services\UserAccountService;
use Carbon\CarbonInterval;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoDataSeeder;
use Database\Seeders\GamesKeysSeeder;
use Database\Seeders\GamesSeeder;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Promise\Create;
use Illuminate\Bus\UniqueLock;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Support\FakesSeedApis;
use Tests\TestCase;
use Throwable;

/**
 * Déroulé, garde-fous et pannes de la seed, sans aucun appel réseau réel.
 */
class RawgSeedTest extends TestCase
{
    use FakesSeedApis, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // La seed de démo dépose des pièces d'identité fictives : pas sur le vrai disque.
        Storage::fake(SellerProfile::DISK);
    }

    public function test_the_seed_imports_then_prices_the_stock_then_creates_accounts_and_orders(): void
    {
        $this->fakeSeedApis();

        $this->artisan('db:seed', ['--class' => DatabaseSeeder::class])
            ->expectsOutputToContain('Page RAWG 1 : 10 jeux retenus, 10/50 au total.')
            ->expectsOutputToContain('Page RAWG 2 : 6 jeux retenus, 16/50 au total.')
            ->expectsOutputToContain('Catalogue : 16 jeux importés, 8 genres, en ')
            ->expectsOutputToContain('Stock ggdeals : 16 jeux à chiffrer sur CheapShark')
            ->expectsOutputToContain('(4 sans prix CheapShark, donc sans stock), en ')
            ->assertSuccessful();

        $hosts = collect(Http::recorded())->map(fn (array $pair): string => parse_url($pair[0]->url(), PHP_URL_HOST))->values();
        $this->assertSame('api.rawg.io', $hosts->first());
        $this->assertLessThan(
            $hosts->search('www.cheapshark.com'),
            $hosts->keys()->filter(fn (int $index): bool => $hosts[$index] !== 'www.cheapshark.com')->max(),
        );

        // Les offres des vendeurs viennent après le stock, donc après les clés.
        $this->assertLessThan(
            GamesKeys::query()->whereNotNull('user_id')->min('id'),
            GamesKeys::query()->whereNull('user_id')->min('id'),
        );
        $this->assertGreaterThanOrEqual(GamesSeeder::MIN_GAMES, Games::query()->count());
        $this->assertGreaterThanOrEqual(GamesSeeder::MIN_GENRES, DB::table('game_types')->count());
        $this->assertGreaterThanOrEqual(60, Order::query()->count());
    }

    public function test_jobs_run_synchronously_even_with_a_database_queue_and_unique_locks_held(): void
    {
        $this->fakeSeedApis();
        config(['queue.default' => 'database']);

        // Verrous laissés par un `games:refresh` dont les jobs attendent un worker.
        $cache = $this->app->make(Cache::class);
        (new UniqueLock($cache))->acquire(new ImportGamesJob(50, 2, 10));
        foreach (range(1, 16) as $gameId) {
            (new UniqueLock($cache))->acquire(new GenerateGameKeysJob($gameId));
        }

        $this->seed(DatabaseSeeder::class);

        $this->assertSame(16, Games::query()->count());
        $this->assertSame(12, GamesKeys::query()->whereNull('user_id')->distinct()->count('game_id'));
        $this->assertSame(0, DB::table('jobs')->count());

        // Les verrous des jobs restés en file ne sont pas relâchés par la seed.
        $this->assertFalse((new UniqueLock($cache))->acquire(new ImportGamesJob(50, 2, 10)));
        $this->assertFalse((new UniqueLock($cache))->acquire(new GenerateGameKeysJob(1)));
    }

    public function test_the_seed_only_prices_and_sells_the_games_it_imported(): void
    {
        $this->fakeSeedApis();
        // Catalogue plus ancien, venu d'un `games:import` antérieur.
        $older = Games::factory()->count(34)->sequence(fn ($sequence) => [
            'licence' => 'RAWG-'.(90000 + $sequence->index),
            'steam_id' => 90000 + $sequence->index,
        ])->create(['updated_at' => now()->subDay()]);

        $this->seed(DatabaseSeeder::class);

        $this->assertCount(16, $this->cheapSharkRequests());
        $this->assertFalse(GamesKeys::query()->whereIn('game_id', $older->modelKeys())->exists());

        // Un import intercalé ne déplace pas la seed : l'étape des clés seule
        // reste sur les jeux mémorisés.
        Games::query()->whereKey($older->modelKeys())->update(['updated_at' => now()->addMinute()]);
        $this->app->make(GamesKeysSeeder::class)->run();
        $this->assertCount(32, $this->cheapSharkRequests());
        $this->assertFalse(GamesKeys::query()->whereIn('game_id', $older->modelKeys())->exists());
    }

    public function test_the_rawg_key_never_appears_in_a_connection_failure(): void
    {
        $this->fakeSeedApis(responses: [
            'api.rawg.io/api/games*' => fn ($request) => Create::rejectionFor(new ConnectException(
                'cURL error 28: Operation timed out after 20001 milliseconds with 0 bytes received (see https://curl.haxx.se/libcurl/c/libcurl-errors.html) for '.$request->url(),
                $request->toPsrRequest(),
            )),
        ]);
        config(['services.rawg.api_key' => 'secret-rawg-key-123']);

        // Côté seed.
        try {
            $this->seed(DatabaseSeeder::class);
            $this->fail('La seed aurait dû s’arrêter.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('RAWG ne répond pas (page 1) : cURL error 28', $exception->getMessage());
            $this->assertStringNotContainsString('secret-rawg-key-123', (string) $exception);
        }

        // Côté worker : ce que reçoivent les journaux et failed_jobs.
        try {
            (new ImportGamesJob(limit: 50))->handle(app(RawgGameImporter::class), app(SteamAppIdResolver::class));
            $this->fail('Le job aurait dû échouer.');
        } catch (ExternalServiceUnavailable $exception) {
            $this->assertStringContainsString('key=***', $exception->getMessage());
            $this->assertStringNotContainsString('secret-rawg-key-123', (string) $exception);
        }
    }

    /**
     * @return array<string, array{0: int}>
     */
    public static function existingOrders(): array
    {
        return ['ancienne seed' => [45], 'juste au-dessus' => [46], 'davantage' => [50], 'au-delà du minimum' => [80]];
    }

    #[DataProvider('existingOrders')]
    public function test_existing_orders_do_not_shrink_the_seed_history(int $existing): void
    {
        $this->fakeSeedApis();
        Order::factory()->count($existing)->create();

        $this->seed(DatabaseSeeder::class);

        $seeded = Order::query()->whereHas('user', fn ($users) => $users->where('email', 'like', '%@ggdeals.test'));
        $this->assertGreaterThanOrEqual(60, $seeded->where('created_at', '>=', now()->subDays(90))->count());
        $this->assertFalse(Order::query()->where('created_at', '>', now())->exists());
        $this->assertFalse(Order::query()->where('paid_at', '>', now())->exists());
    }

    public function test_the_second_admin_alone_does_not_pass_for_a_complete_seed(): void
    {
        $this->fakeSeedApis();
        User::factory()->admin()->create(['email' => 'admin2@ggdeals.test']);

        $this->seed(DatabaseSeeder::class);

        $this->assertGreaterThanOrEqual(60, Order::query()->count());
        $this->assertTrue(GamesKeys::query()->whereNotNull('user_id')->where('status', GameKeyStatus::AVAILABLE)->exists());
        $this->assertSame(1, User::query()->where('email', 'admin2@ggdeals.test')->count());
    }

    public function test_the_seed_marks_one_sold_stock_key(): void
    {
        $this->fakeSeedApis();

        $this->seed(DatabaseSeeder::class);

        $marked = GamesKeys::query()->where('code_hash', GamesKeys::hashCode(DemoDataSeeder::SEED_MARK))->sole();
        $this->assertNull($marked->user_id);
        $this->assertSame(GameKeyStatus::SOLD, $marked->status);
        $this->assertTrue($marked->orders()->where('status', StatusEnum::PAID)->exists());
    }

    public function test_normal_use_of_the_site_does_not_block_a_rerun(): void
    {
        $this->fakeSeedApis();
        $this->seed(DatabaseSeeder::class);

        // Ce qu'un utilisateur ou un admin peut faire pendant une démonstration.
        $accounts = app(UserAccountService::class);
        User::query()->where('email', 'refuse@ggdeals.test')->sole()->update(['email' => 'remi@ggdeals.test']);
        $suspended = User::query()->where('email', 'suspendu@ggdeals.test')->sole();
        $suspended->update(['suspended_at' => null]);
        $accounts->close($suspended);
        $accounts->close(User::query()->where('email', 'vendeur@ggdeals.test')->sole());
        $accounts->close(User::query()->where('email', 'acheteur@ggdeals.test')->sole());
        GamesKeys::query()->whereNotNull('user_id')->where('status', GameKeyStatus::AVAILABLE)->whereDoesntHave('orders')->delete();
        $counts = $this->rowCounts();

        $this->artisan('db:seed', ['--class' => DatabaseSeeder::class])
            ->expectsOutputToContain('Comptes et commandes : déjà présents, rien à créer.')
            ->assertSuccessful();

        $this->assertSame($counts, $this->rowCounts());
    }

    public function test_an_anonymized_seller_from_an_older_seed_does_not_block_the_seed(): void
    {
        $this->fakeSeedApis();
        $seller = User::factory()->seller()->create();
        $key = GamesKeys::factory()->create(['user_id' => $seller->id, 'status' => GameKeyStatus::SOLD]);
        $order = Order::factory()->create(['status' => StatusEnum::PAID, 'paid_at' => now()]);
        $order->gameKeys()->attach($key->id, ['unit_price' => $key->price]);
        app(UserAccountService::class)->close($seller);

        $this->seed(DatabaseSeeder::class);

        $this->assertGreaterThanOrEqual(61, Order::query()->count());
        $this->assertTrue(GamesKeys::codeExists(DemoDataSeeder::SEED_MARK));
    }

    public function test_a_reused_demo_account_in_another_state_is_reported(): void
    {
        $this->fakeSeedApis();
        User::factory()->create(['email' => 'admin2@ggdeals.test']);
        User::factory()->create(['email' => 'suspendu@ggdeals.test']);

        $this->artisan('db:seed', ['--class' => DatabaseSeeder::class])
            ->expectsOutputToContain('Compte admin2@ggdeals.test repris tel quel, mais rôle user au lieu de admin')
            ->expectsOutputToContain('Compte suspendu@ggdeals.test repris tel quel, mais non suspendu')
            ->assertSuccessful();

        $this->assertSame(UserRole::USER, User::query()->where('email', 'admin2@ggdeals.test')->sole()->role);
    }

    public function test_the_seed_dates_stay_coherent_just_after_midnight(): void
    {
        $this->fakeSeedApis();
        $this->freezeSeedClock('2026-11-04 00:05:00');

        $this->seed(DatabaseSeeder::class);

        $this->assertFalse(Order::query()->where('created_at', '>', now())->exists());
        $this->assertFalse(Order::query()->where('paid_at', '>', now())->exists());
        $this->assertFalse(Order::query()->whereColumn('paid_at', '<', 'created_at')->exists());
        $this->assertTrue(Order::query()->where('paid_at', '>=', today())->exists());
    }

    public function test_outside_the_seed_the_next_import_page_still_goes_to_the_queue(): void
    {
        $this->fakeSeedApis();
        Queue::fake();

        (new ImportGamesJob(limit: 50))->handle(app(RawgGameImporter::class), app(SteamAppIdResolver::class));

        Queue::assertPushed(ImportGamesJob::class, fn (ImportGamesJob $job): bool => $job->page === 2 && $job->importedCount === 10);
        $this->assertSame(10, Games::query()->count());
    }

    public function test_the_cheapshark_delay_is_respected_between_two_calls(): void
    {
        $this->fakeSeedApis();
        config(['services.cheapshark.request_delay_ms' => 1100, 'services.steam.search_delay_ms' => 250]);

        $this->seed(DatabaseSeeder::class);

        // Une attente avant chacun des 16 appels CheapShark, aucune n'est sautée.
        $this->assertSame(16, collect(Http::recorded())->filter(fn (array $pair): bool => str_contains($pair[0]->url(), 'cheapshark.com'))->count());
        Sleep::assertSlept(fn (CarbonInterval $duration): bool => (int) $duration->totalMilliseconds === 1100, 16);
    }

    public function test_a_cheapshark_429_is_retried_after_the_wait_it_asks_for(): void
    {
        $calls = 0;
        $this->fakeSeedApis(responses: [
            'www.cheapshark.com/api/1.0/games*' => function (Request $request) use (&$calls) {
                if (++$calls <= 2) {
                    return Http::response('Too Many Requests', 429, ['Retry-After' => '3']);
                }

                return Http::response($this->cheapSharkGames((int) $request['steamAppID']));
            },
        ]);

        $this->artisan('db:seed', ['--class' => DatabaseSeeder::class])
            ->doesntExpectOutputToContain('Prix de repli')
            ->assertSuccessful();

        // Deux attentes de 3 s (Retry-After), puis le vrai prix CheapShark.
        Sleep::assertSlept(fn (CarbonInterval $duration): bool => (int) $duration->totalMilliseconds === 3000, 2);
        $game = Games::query()->whereNotNull('steam_id')->get()->first(fn (Games $game): bool => $game->steam_id % 4 !== 0);
        $this->assertSame($this->cheapSharkPrice($game->steam_id), (float) $game->initial_price);
        $this->assertGreaterThanOrEqual(60, Order::query()->count());
    }

    public function test_a_lasting_cheapshark_429_finishes_the_seed_with_fallback_prices(): void
    {
        $this->fakeSeedApis(responses: [
            'www.cheapshark.com/api/1.0/games*' => Http::response('Too Many Requests', 429),
        ]);

        $this->artisan('db:seed', ['--class' => DatabaseSeeder::class])
            ->expectsOutputToContain('CheapShark limite les requêtes (HTTP 429')
            ->expectsOutputToContain('16 jeux ont un prix de repli')
            ->assertSuccessful();

        // Un seul jeu a essayé CheapShark (4 fois, attentes de 2, 4 puis 8 s) ; les suivants ne l'appellent plus.
        $this->assertCount(CheapSharkPriceResolver::ATTEMPTS, $this->cheapSharkRequests());
        foreach ([2000, 4000, 8000] as $wait) {
            Sleep::assertSlept(fn (CarbonInterval $duration): bool => (int) $duration->totalMilliseconds === $wait, 1);
        }

        // Tous les jeux ont du stock, à un prix plausible, et la démo est complète.
        $this->assertSame(16, GamesKeys::query()->whereNull('user_id')->distinct()->count('game_id'));
        $this->assertFalse(Games::query()->where(fn ($query) => $query->where('initial_price', '<', 4.99)->orWhere('initial_price', '>', 59.99))->exists());
        $this->assertGreaterThanOrEqual(60, Order::query()->count());
    }

    public function test_the_import_limit_is_read_from_the_documented_variable(): void
    {
        $this->fakeSeedApis(games: 30);
        config(['services.rawg.seed_limit' => 12]);

        $this->seed(DatabaseSeeder::class);

        $this->assertSame(12, Games::query()->count());
        $this->assertStringContainsString('RAWG_SEED_LIMIT=50', file_get_contents(base_path('.env.example')));
    }

    public function test_a_limit_below_the_minimum_stops_before_any_write(): void
    {
        $this->fakeSeedApis();
        config(['services.rawg.seed_limit' => 5]);

        $this->assertSeedFails('RAWG_SEED_LIMIT doit être un entier d\'au moins 12');

        Http::assertNothingSent();
        $this->assertDatabaseEmpty('games');
    }

    public function test_without_a_rawg_key_the_seed_stops_before_any_write(): void
    {
        $this->fakeSeedApis();
        config(['services.rawg.api_key' => null]);

        $this->assertSeedFails('Seed interrompue avant toute écriture : RAWG_API_KEY est absente ou vide');

        Http::assertNothingSent();
        $this->assertDatabaseEmpty('games');
        $this->assertDatabaseEmpty('users');
        $this->assertDatabaseEmpty('game_key');
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: string}>
     */
    public static function failingServices(): array
    {
        return [
            'RAWG en erreur' => ['api.rawg.io/api/games*', 'error', 'RAWG est indisponible : RAWG a répondu HTTP 503'],
            'RAWG injoignable' => ['api.rawg.io/api/games*', 'connection', 'RAWG est indisponible : RAWG ne répond pas'],
            'Steam en erreur' => ['store.steampowered.com/api/storesearch/*', 'error', 'Steam est indisponible : Steam a répondu HTTP 503'],
            'Steam injoignable' => ['store.steampowered.com/api/storesearch/*', 'connection', 'Steam est indisponible : Steam ne répond pas'],
            'CheapShark en erreur' => ['www.cheapshark.com/api/1.0/games*', 'error', 'CheapShark est indisponible : CheapShark a répondu HTTP 503'],
            'CheapShark injoignable' => ['www.cheapshark.com/api/1.0/games*', 'connection', 'CheapShark est indisponible : CheapShark ne répond pas'],
        ];
    }

    #[DataProvider('failingServices')]
    public function test_an_api_failure_stops_the_seed_and_names_the_service(string $pattern, string $failure, string $message): void
    {
        $this->fakeSeedApis(responses: [
            $pattern => $failure === 'error' ? Http::response('Service Unavailable', 503) : Http::failedConnection(),
        ]);

        $this->assertSeedFails($message);

        $this->assertDatabaseEmpty('users');
        $this->assertDatabaseEmpty('orders');
        $this->assertFalse(GamesKeys::query()->whereNotNull('user_id')->exists());
    }

    public function test_too_few_games_stop_the_seed(): void
    {
        $this->fakeSeedApis(games: 5);

        $this->assertSeedFails("l'import RAWG n'a donné que 5 jeux avec un Steam AppID, il en faut au moins 12");

        $this->assertDatabaseEmpty('users');
        $this->assertDatabaseEmpty('game_key');
    }

    public function test_too_few_genres_stop_the_seed(): void
    {
        $this->fakeSeedApis(genres: 3);

        $this->assertSeedFails('les jeux importés ne couvrent que 3 genres, il en faut au moins 6');

        $this->assertDatabaseEmpty('users');
        $this->assertDatabaseEmpty('game_key');
    }

    public function test_seeding_again_creates_nothing_more_and_updates_the_stock_price(): void
    {
        $this->fakeSeedApis();
        $this->seed(DatabaseSeeder::class);

        $counts = $this->rowCounts();
        $soldPrices = GamesKeys::query()->where('status', '!=', GameKeyStatus::AVAILABLE)->orderBy('id')->pluck('price', 'id');
        $availableStock = GamesKeys::query()->whereNull('user_id')->where('status', GameKeyStatus::AVAILABLE)->orderBy('id')->pluck('id');

        $this->cheapSharkPriceFactor = 2.0;
        $this->seed(DatabaseSeeder::class);

        $this->assertSame($counts, $this->rowCounts());
        $this->assertEquals($soldPrices, GamesKeys::query()->where('status', '!=', GameKeyStatus::AVAILABLE)->orderBy('id')->pluck('price', 'id'));

        $stock = GamesKeys::query()->with('game')->whereNull('user_id')->where('status', GameKeyStatus::AVAILABLE)->orderBy('id')->get();
        $this->assertEquals($availableStock, $stock->pluck('id'));
        foreach ($stock as $key) {
            $this->assertEqualsWithDelta(round($this->cheapSharkPrice($key->game->steam_id) * 1.10, 2), (float) $key->price, 0.001);
        }
    }

    public function test_a_failure_while_creating_accounts_leaves_no_half_created_account_or_order(): void
    {
        $this->fakeSeedApis();
        $this->mock(UserAccountService::class)->shouldReceive('close')->andThrow(new RuntimeException('panne'));

        $this->assertSeedFails('panne');

        $this->assertDatabaseEmpty('users');
        $this->assertDatabaseEmpty('orders');
        $this->assertDatabaseEmpty('products_orders');
        $this->assertFalse(GamesKeys::query()->whereNotNull('user_id')->exists());
        $this->assertSame(16, Games::query()->count());
        $this->assertTrue(GamesKeys::query()->whereNull('user_id')->exists());

        $this->forgetMock(UserAccountService::class);
        $this->seed(DatabaseSeeder::class);

        $this->assertGreaterThanOrEqual(60, Order::query()->count());
        $this->assertSame(1, User::query()->whereNotNull('anonymized_at')->count());
    }

    /**
     * @return array<string, array{0: class-string}>
     */
    public static function seeders(): array
    {
        return [
            'DatabaseSeeder' => [DatabaseSeeder::class],
            'GamesSeeder' => [GamesSeeder::class],
            'GamesKeysSeeder' => [GamesKeysSeeder::class],
            'DemoDataSeeder' => [DemoDataSeeder::class],
        ];
    }

    /**
     * @param  class-string  $seeder
     */
    #[DataProvider('seeders')]
    public function test_each_seeder_refuses_to_run_outside_local_and_testing(string $seeder): void
    {
        $this->fakeSeedApis();
        $this->app['env'] = 'production';

        try {
            // Appel direct : en production, db:seed demanderait d'abord une confirmation.
            $this->app->make($seeder)->run();
            $this->fail("{$seeder} a tourné en production.");
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('réservées aux environnements local et testing', $exception->getMessage());
        }

        Http::assertNothingSent();
        $this->assertDatabaseEmpty('users');
        $this->assertDatabaseEmpty('games');
    }

    public function test_the_keys_and_accounts_seeders_need_the_catalogue_first(): void
    {
        $this->fakeSeedApis();

        foreach ([GamesKeysSeeder::class, DemoDataSeeder::class] as $seeder) {
            try {
                $this->app->make($seeder)->run();
                $this->fail("{$seeder} a tourné sans catalogue.");
            } catch (RuntimeException $exception) {
                $this->assertStringContainsString('aucun catalogue de seed connu', $exception->getMessage());
            }
        }

        Http::assertNothingSent();
    }

    /**
     * La seed s'arrête par une exception dont le message est affiché par db:seed.
     */
    private function assertSeedFails(string $message): void
    {
        try {
            $this->seed(DatabaseSeeder::class);
        } catch (Throwable $exception) {
            $this->assertStringContainsString($message, $exception->getMessage());

            return;
        }

        $this->fail('La seed aurait dû s’arrêter.');
    }

    /**
     * @return Collection<int, array{0: Request, 1: mixed}>
     */
    private function cheapSharkRequests(): Collection
    {
        return collect(Http::recorded())->filter(fn (array $pair): bool => str_contains($pair[0]->url(), 'cheapshark.com'));
    }

    /**
     * @return array<string, int>
     */
    private function rowCounts(): array
    {
        return collect(['users', 'games', 'game_types', 'game_game_type', 'game_key', 'orders', 'products_orders'])
            ->mapWithKeys(fn (string $table): array => [$table => DB::table($table)->count()])
            ->all();
    }
}
