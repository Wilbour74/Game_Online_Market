<?php

namespace Tests\Feature;

use App\Enums\GameKeyStatus;
use App\Jobs\GenerateGameKeysJob;
use App\Jobs\ImportGamesJob;
use App\Models\Games;
use App\Models\GamesKeys;
use App\Models\GameType;
use App\Models\Order;
use App\Models\User;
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
        $this->assertSame('9.99', $game->fresh()->initial_price);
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

    public function test_catalog_counts_offers_on_sale_and_shows_the_lowest_paid_price(): void
    {
        $this->withoutVite();
        $game = Games::factory()->create(['initial_price' => '59.99']);
        $seller = User::factory()->seller()->create();
        $suspended = User::factory()->seller()->suspended()->create();

        GamesKeys::factory()->create(['game_id' => $game->id, 'price' => 24.99]);
        // 30 € avec 50 % de promotion : 15 € payés, l'offre la moins chère.
        GamesKeys::factory()->forSeller($seller)->create(['game_id' => $game->id, 'price' => 30, 'promotion' => 50]);
        GamesKeys::factory()->forSeller($seller)->create(['game_id' => $game->id, 'price' => 18.50]);
        // Ni en vente ni comptées : clés réservée, vendue, ou d'un vendeur suspendu.
        GamesKeys::factory()->reserved()->create(['game_id' => $game->id, 'price' => 1]);
        GamesKeys::factory()->sold()->create(['game_id' => $game->id, 'price' => 1]);
        GamesKeys::factory()->forSeller($suspended)->create(['game_id' => $game->id, 'price' => 1]);

        $this->get(route('games.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Games/Index')
                ->where('games.data.0.id', $game->id)
                ->where('games.data.0.initial_price', '59.99')
                ->where('games.data.0.available_keys_count', 3)
                ->where('games.data.0.lowest_key_price', fn ($price): bool => (float) $price === 15.0));
    }

    public function test_a_game_without_offer_has_no_price(): void
    {
        $this->withoutVite();
        $game = Games::factory()->create(['initial_price' => null]);
        GamesKeys::factory()->sold()->create(['game_id' => $game->id]);

        $this->get(route('games.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('games.data.0.available_keys_count', 0)
                ->where('games.data.0.lowest_key_price', null));
    }

    public function test_game_details_list_only_keys_currently_on_sale_without_exposing_codes(): void
    {
        $this->withoutVite();
        $game = Games::factory()->create([
            'name' => 'Example game',
            'steam_id' => 123456,
            'initial_price' => 59.99,
        ]);
        $game->types()->attach(GameType::factory()->create(['name' => 'Action'])->id);
        $seller = User::factory()->seller()->create(['name' => 'Sonia Marchand']);
        $seller->sellerProfile->update(['pseudo' => 'NeoKeys']);
        $hiddenCode = 'NEVER-SHOW-THIS-KEY';

        GamesKeys::factory()->create(['game_id' => $game->id, 'price' => 24.99]);
        GamesKeys::factory()->forSeller($seller)->create([
            'game_id' => $game->id,
            'price' => 30,
            'promotion' => 50,
        ]);
        GamesKeys::factory()->reserved()->create(['game_id' => $game->id, 'code' => $hiddenCode]);
        GamesKeys::factory()->sold()->create(['game_id' => $game->id]);
        GamesKeys::factory()->forSeller(User::factory()->seller()->suspended()->create())
            ->create(['game_id' => $game->id, 'price' => 1]);

        $response = $this->get(route('games.show', $game));

        $response->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Games/Show')
                ->where('game.name', 'Example game')
                ->where('game.steam_url', 'https://store.steampowered.com/app/123456')
                ->where('game.types.0.name', 'Action')
                ->has('offers', 2)
                ->where('offers.0.seller', 'NeoKeys')
                ->where('offers.0.paid_price', fn ($price): bool => (float) $price === 15.0)
                ->where('offers.1.paid_price', fn ($price): bool => (float) $price === 24.99)
                ->missing('offers.0.code'));
        $response->assertDontSee($hiddenCode);
    }

    public function test_catalog_paginates_games_in_a_stable_order(): void
    {
        $this->withoutVite();
        $games = Games::factory()->count(13)->create();

        $this->get(route('games.index', ['page' => 2]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Games/Index')
                ->where('games.current_page', 2)
                ->where('games.per_page', 12)
                ->where('games.total', 13)
                ->has('games.data', 1)
                ->where('games.data.0.id', $games->last()->id)
                ->where('games.links.1.label', '1')
                ->where('games.links.2.label', '2')
                ->where('games.links.2.active', true));
    }
}
