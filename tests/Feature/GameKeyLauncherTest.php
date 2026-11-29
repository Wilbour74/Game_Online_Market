<?php

namespace Tests\Feature;

use App\Enums\Launcher;
use App\Jobs\GenerateGameKeysJob;
use App\Models\Games;
use App\Models\GamesKeys;
use App\Models\User;
use App\Services\CheapSharkPriceResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\BuildsSales;
use Tests\TestCase;

/**
 * Launcher d'activation d'une clé : saisie vendeur, stock ggdeals et affichage.
 * Le filtre du catalogue est dans GameCatalogFiltersTest, la migration dans
 * LauncherMigrationTest.
 */
class GameKeyLauncherTest extends TestCase
{
    use BuildsSales, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function validKey(array $overrides = []): array
    {
        return [
            'game_id' => Games::factory()->create()->id,
            'launcher' => 'epic',
            'code' => 'LAUN-CHER-0001',
            'price' => 19.99,
            'promotion' => null,
            ...$overrides,
        ];
    }

    public function test_the_launcher_is_required_comes_from_the_closed_list_and_changes_while_available(): void
    {
        $seller = User::factory()->seller()->create();

        $this->actingAs($seller)
            ->post('/seller/keys', $this->validKey(['launcher' => 'ubisoft']))
            ->assertSessionHasNoErrors();
        $this->assertSame(Launcher::UBISOFT, GamesKeys::query()->sole()->launcher);

        foreach (['', 'battlenet', 'STEAM', ['steam']] as $launcher) {
            $this->actingAs($seller)
                ->post('/seller/keys', $this->validKey(['launcher' => $launcher, 'code' => 'OTHER-CODE-'.json_encode($launcher)]))
                ->assertSessionHasErrors('launcher');
        }
        $this->assertSame(1, GamesKeys::query()->count());

        $key = GamesKeys::factory()->forSeller($seller)->create(['price' => 10]);
        $this->actingAs($seller)
            ->patch("/seller/keys/{$key->id}", ['launcher' => 'origin', 'price' => 10])
            ->assertSessionHasErrors('launcher');
        $this->actingAs($seller)
            ->patch("/seller/keys/{$key->id}", ['launcher' => 'ea', 'price' => 10, 'promotion' => null])
            ->assertSessionHas('success');
        $this->assertSame(Launcher::EA, $key->refresh()->launcher);
    }

    public function test_the_launcher_of_a_reserved_sold_or_ordered_key_is_locked(): void
    {
        $seller = User::factory()->seller()->create();
        $reserved = GamesKeys::factory()->reserved()->forSeller($seller)->create();
        $sold = GamesKeys::factory()->sold()->forSeller($seller)->create();
        $ordered = GamesKeys::factory()->forSeller($seller)->create();
        $this->pendingOrder([[$ordered, 5]]);

        foreach ([$reserved, $sold, $ordered] as $key) {
            $this->actingAs($seller)
                ->patch("/seller/keys/{$key->id}", ['launcher' => 'gog', 'price' => 5])
                ->assertSessionHas('error');

            $this->assertSame(Launcher::STEAM, $key->refresh()->launcher);
        }
    }

    public function test_the_ggdeals_stock_is_created_on_steam(): void
    {
        config(['services.cheapshark.request_delay_ms' => 0]);
        Http::fake([
            'www.cheapshark.com/api/1.0/games*' => Http::response([[
                'gameID' => '36',
                'steamAppID' => '620',
                'cheapest' => '9.99',
            ]]),
        ]);
        Http::preventStrayRequests();
        $game = Games::factory()->create(['steam_id' => 620]);
        // Une offre de vendeur sur un autre launcher n'est pas du stock.
        GamesKeys::factory()->forSeller(User::factory()->seller()->create())->onLauncher(Launcher::GOG)->create(['game_id' => $game->id]);

        (new GenerateGameKeysJob($game->id))->handle(app(CheapSharkPriceResolver::class));

        $stock = GamesKeys::query()->where('game_id', $game->id)->whereNull('user_id')->get();
        $this->assertGreaterThanOrEqual(5, $stock->count());
        $this->assertTrue($stock->every(fn (GamesKeys $key): bool => $key->launcher === Launcher::STEAM));
    }

    /** @return array{0: Games, 1: GamesKeys, 2: GamesKeys, 3: GamesKeys} */
    private function gameWithThreeLaunchers(): array
    {
        $game = Games::factory()->create(['initial_price' => 40]);
        $steam = GamesKeys::factory()->create(['game_id' => $game->id, 'price' => 10]);
        $gogDear = GamesKeys::factory()->onLauncher(Launcher::GOG)->create(['game_id' => $game->id, 'price' => 30]);
        $gogCheap = GamesKeys::factory()->onLauncher(Launcher::GOG)->create(['game_id' => $game->id, 'price' => 25]);

        return [$game, $steam, $gogDear, $gogCheap];
    }

    public function test_the_game_page_puts_the_filtered_launchers_first_and_an_unmatched_filter_shows_everything(): void
    {
        [$game, $steam, $gogDear, $gogCheap] = $this->gameWithThreeLaunchers();

        $this->get(route('games.show', ['game' => $game, 'launchers' => ['gog']]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('offers.0.id', $gogCheap->id)
                ->where('offers.1.id', $gogDear->id)
                ->where('offers.2.id', $steam->id)
                ->where('offers.2.matches_filter', false)
                ->where('launcher_filter.matching_count', 2));

        $this->get(route('games.show', ['game' => $game, 'launchers' => ['ea']]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('offers.0.id', $steam->id)->where('launcher_filter', null));

        $this->get(route('games.show', ['game' => $game, 'launchers' => ['nintendo']]))
            ->assertRedirect(route('games.show', $game))
            ->assertSessionHas('error');
    }

    public function test_the_cart_the_order_and_the_seller_keys_show_the_launcher(): void
    {
        $key = GamesKeys::factory()->onLauncher(Launcher::EPIC)->create(['price' => 12]);

        $this->postJson(route('cart.items.store'), ['offer_id' => $key->id])
            ->assertOk()
            ->assertJsonPath('items.0.launcher', 'epic')
            ->assertJsonPath('items.0.launcherLabel', 'Epic Games');

        $buyer = User::factory()->create();
        $seller = User::factory()->seller()->create();
        $sold = GamesKeys::factory()->sold()->forSeller($seller)->onLauncher(Launcher::UBISOFT)->create();
        $order = $this->paidOrder([[$sold, 9.5]], buyer: $buyer);

        $line = $this->props($this->actingAs($buyer)->get(route('profile.orders.show', $order))->assertOk())['order']['lines'][0];
        $this->assertSame('Ubisoft Connect', $line['launcher_label']);

        $row = $this->props($this->actingAs($seller)->get('/seller/keys')->assertOk())['keys']['data'][0];
        $this->assertSame('ubisoft', $row['launcher']);
    }
}
