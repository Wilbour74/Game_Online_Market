<?php

namespace Tests\Feature;

use App\Enums\GameKeyStatus;
use App\Jobs\GenerateGameKeysJob;
use App\Jobs\ImportGamesJob;
use App\Models\Games;
use App\Models\GamesKeys;
use App\Models\Order;
use App\Services\CheapSharkPriceResolver;
use App\Services\RawgGameImporter;
use App\Services\SteamAppIdResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class GameCatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_orchestration_queues_import_and_then_key_generation(): void
    {
        config(['services.rawg.api_key' => 'test-key']);
        Queue::fake();

        $this->artisan('games:refresh', ['--limit' => 100])->assertSuccessful();
        Queue::assertPushed(ImportGamesJob::class, fn (ImportGamesJob $job): bool => $job->limit === 100
            && $job->generateDemoKeys);

        $steamGame = Games::factory()->create(['steam_id' => 620]);
        Games::factory()->create(['steam_id' => null]);
        Http::fake([
            'api.rawg.io/api/games*' => Http::response(['next' => null, 'results' => []]),
        ]);

        (new ImportGamesJob(limit: 1, generateDemoKeys: true))
            ->handle(
                app(RawgGameImporter::class),
                app(SteamAppIdResolver::class),
                app(CheapSharkPriceResolver::class),
            );

        Queue::assertPushed(GenerateGameKeysJob::class, fn (GenerateGameKeysJob $job): bool => $job->gameId === $steamGame->id);
        Queue::assertPushed(GenerateGameKeysJob::class, 1);
    }

    public function test_import_saves_a_game_only_after_an_exact_steam_match(): void
    {
        config(['services.steam.search_delay_ms' => 0]);
        Http::fake([
            'store.steampowered.com/api/storesearch/*' => Http::response([
                'items' => [
                    ['type' => 'app', 'name' => 'Example Game Deluxe', 'id' => 999],
                    ['type' => 'app', 'name' => 'Example Game', 'id' => 123456],
                ],
            ]),
            'www.cheapshark.com/api/1.0/games*' => Http::response([[
                'gameID' => '36',
                'steamAppID' => '123456',
                'cheapest' => '19.99',
            ]]),
        ]);
        config(['services.cheapshark.request_delay_ms' => 0]);

        app(RawgGameImporter::class)->importPage([[
            'id' => 987,
            'name' => 'Example Game',
            'genres' => [],
        ]], 1, app(SteamAppIdResolver::class), app(CheapSharkPriceResolver::class));

        $this->assertDatabaseHas('games', [
            'licence' => 'RAWG-987',
            'steam_id' => 123456,
            'initial_price' => '19.99',
        ]);
    }

    public function test_database_seeder_refreshes_initial_prices_for_games_with_a_steam_id(): void
    {
        config(['services.cheapshark.request_delay_ms' => 0]);
        Http::fake([
            'www.cheapshark.com/api/1.0/games*' => Http::response([[
                'gameID' => '36',
                'steamAppID' => '620',
                'cheapest' => '9.99',
            ]]),
        ]);
        $game = Games::factory()->create([
            'steam_id' => 620,
            'initial_price' => null,
        ]);
        Games::factory()->create(['steam_id' => null]);

        $this->seed();

        $this->assertDatabaseHas('games', [
            'id' => $game->id,
            'initial_price' => '9.99',
        ]);
        Http::assertSentCount(1);
    }

    public function test_key_job_generates_and_reuses_codes_at_cheapshark_price_plus_ten_percent(): void
    {
        config(['services.cheapshark.request_delay_ms' => 0]);
        Http::fake([
            'www.cheapshark.com/api/1.0/games*' => Http::response([[
                'gameID' => '36',
                'steamAppID' => '620',
                'cheapest' => '9.99',
            ]]),
        ]);
        $game = Games::factory()->create(['steam_id' => 620]);

        (new GenerateGameKeysJob($game->id))->handle(app(CheapSharkPriceResolver::class));

        $keys = GamesKeys::query()->where('game_id', $game->id)->orderBy('id')->get();
        $this->assertGreaterThanOrEqual(5, $keys->count());
        $this->assertLessThanOrEqual(10, $keys->count());
        $this->assertSame('10.99', $keys->first()->price);
        $this->assertTrue($keys->every(fn (GamesKeys $key): bool => $key->user_id === null
            && $key->status === GameKeyStatus::AVAILABLE
            && preg_match('/^[A-Z0-9]{32}$/', $key->code) === 1));

        $codes = $keys->pluck('code')->all();
        (new GenerateGameKeysJob($game->id))->handle(app(CheapSharkPriceResolver::class));
        $this->assertSame($codes, GamesKeys::query()->where('game_id', $game->id)->orderBy('id')->pluck('code')->all());
    }

    public function test_catalog_displays_the_lowest_price_for_available_keys(): void
    {
        $game = Games::factory()->create(['initial_price' => '59.99']);

        GamesKeys::query()->create([
            'code' => 'AVAILABLE-KEY-LOW',
            'status' => 'awaiting payment',
            'game_id' => $game->id,
            'price' => '14.99',
        ]);
        GamesKeys::query()->create([
            'code' => 'AVAILABLE-KEY-HIGH',
            'status' => 'awaiting payment',
            'game_id' => $game->id,
            'price' => '24.99',
        ]);
        GamesKeys::query()->create([
            'code' => 'PAID-KEY',
            'status' => 'paid',
            'game_id' => $game->id,
            'price' => '4.99',
        ]);

        $this->get(route('games.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Games/Index')
                ->where('games.data.0.id', $game->id)
                ->where('games.data.0.available_keys_count', 2)
                ->where('games.data.0.lowest_key_price', fn ($price) => (float) $price === 14.99));
    }

    public function test_catalog_paginates_games_in_a_stable_order(): void
    {
        $games = Games::factory()->count(11)->create();

        $this->get(route('games.index', ['page' => 2]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Games/Index')
                ->where('games.current_page', 2)
                ->where('games.per_page', 10)
                ->where('games.total', 11)
                ->has('games.data', 1)
                ->where('games.data.0.id', $games->last()->id)
                ->where('games.links.1.label', '1')
                ->where('games.links.2.label', '2')
                ->where('games.links.2.active', true));
    }

    public function test_key_job_leaves_keys_attached_to_an_order_untouched(): void
    {
        config(['services.cheapshark.request_delay_ms' => 0]);
        Http::fake([
            'www.cheapshark.com/api/1.0/games*' => Http::response([[
                'gameID' => '36',
                'steamAppID' => '620',
                'cheapest' => '9.99',
            ]]),
        ]);
        $game = Games::factory()->create(['steam_id' => 620]);
        $attached = GamesKeys::factory()->create(['game_id' => $game->id, 'price' => 50]);
        Order::factory()->paid()->create()->gameKeys()->attach($attached->id, ['unit_price' => 50]);

        (new GenerateGameKeysJob($game->id))->handle(app(CheapSharkPriceResolver::class));

        $this->assertSame('50.00', $attached->fresh()->price);
    }
}
