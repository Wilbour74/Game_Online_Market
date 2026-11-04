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
            ->handle(app(RawgGameImporter::class), app(SteamAppIdResolver::class));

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
        ]);

        app(RawgGameImporter::class)->importPage([[
            'id' => 987,
            'name' => 'Example Game',
            'genres' => [],
        ]], 1, app(SteamAppIdResolver::class));

        $this->assertDatabaseHas('games', [
            'licence' => 'RAWG-987',
            'steam_id' => 123456,
        ]);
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
