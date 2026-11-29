<?php

namespace Tests\Feature;

use App\Enums\GameKeyStatus;
use App\Exceptions\ExternalServiceUnavailable;
use App\Jobs\ImportGamesJob;
use App\Models\Games;
use App\Models\GamesKeys;
use App\Models\Order;
use App\Models\SellerProfile;
use App\Services\CheapSharkPriceResolver;
use App\Services\RawgGameImporter;
use App\Services\SteamAppIdResolver;
use Carbon\CarbonInterval;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoDataSeeder;
use Database\Seeders\GamesKeysSeeder;
use Database\Seeders\GamesSeeder;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Promise\Create;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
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

        $marked = GamesKeys::query()->where('code_hash', GamesKeys::hashCode(DemoDataSeeder::SEED_MARK))->sole();
        $this->assertSame(GameKeyStatus::SOLD, $marked->status);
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

    public function test_an_api_failure_stops_the_seed_and_names_the_service(): void
    {
        $this->fakeSeedApis(responses: [
            'www.cheapshark.com/api/1.0/games*' => Http::response('Service Unavailable', 503),
        ]);

        $this->assertSeedFails('CheapShark est indisponible : CheapShark a répondu HTTP 503');

        $this->assertDatabaseEmpty('users');
        $this->assertDatabaseEmpty('orders');
        $this->assertFalse(GamesKeys::query()->whereNotNull('user_id')->exists());
    }

    public function test_each_seeder_refuses_to_run_outside_local_and_testing(): void
    {
        $this->fakeSeedApis();
        $this->app['env'] = 'production';

        foreach ([DatabaseSeeder::class, GamesSeeder::class, GamesKeysSeeder::class, DemoDataSeeder::class] as $seeder) {
            try {
                // Appel direct : en production, db:seed demanderait d'abord une confirmation.
                $this->app->make($seeder)->run();
                $this->fail("{$seeder} a tourné en production.");
            } catch (RuntimeException $exception) {
                $this->assertStringContainsString('réservées aux environnements local et testing', $exception->getMessage());
            }
        }

        Http::assertNothingSent();
        $this->assertDatabaseEmpty('users');
        $this->assertDatabaseEmpty('games');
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
