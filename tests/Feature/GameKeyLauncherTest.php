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
use PHPUnit\Framework\Attributes\DataProvider;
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

    public function test_each_launcher_has_a_french_label_in_display_order(): void
    {
        $this->assertSame([
            ['value' => 'steam', 'label' => 'Steam'],
            ['value' => 'epic', 'label' => 'Epic Games'],
            ['value' => 'gog', 'label' => 'GOG'],
            ['value' => 'ea', 'label' => 'EA app'],
            ['value' => 'ubisoft', 'label' => 'Ubisoft Connect'],
        ], Launcher::options());
        $this->assertSame([Launcher::STEAM, Launcher::GOG], Launcher::sorted(['gog', Launcher::STEAM, 'gog']));
    }

    public function test_a_seller_lists_a_key_on_the_chosen_launcher(): void
    {
        $seller = User::factory()->seller()->create();

        $this->actingAs($seller)
            ->post('/seller/keys', $this->validKey(['launcher' => 'ubisoft']))
            ->assertSessionHasNoErrors();

        $this->assertSame(Launcher::UBISOFT, GamesKeys::query()->sole()->launcher);
    }

    /**
     * @return array<string, array{0: mixed, 1: string}>
     */
    public static function invalidLaunchers(): array
    {
        return [
            'absent' => [null, 'Choisissez le launcher sur lequel la clé s\'active.'],
            'vide' => ['', 'Choisissez le launcher sur lequel la clé s\'active.'],
            'inconnu' => ['battlenet', 'Ce launcher n\'est pas proposé sur ggdeals.'],
            'en majuscules' => ['STEAM', 'Ce launcher n\'est pas proposé sur ggdeals.'],
            'tableau' => [['steam'], 'Ce launcher n\'est pas proposé sur ggdeals.'],
        ];
    }

    #[DataProvider('invalidLaunchers')]
    public function test_the_launcher_is_required_and_comes_from_the_closed_list(mixed $launcher, string $message): void
    {
        $seller = User::factory()->seller()->create();
        $payload = $this->validKey(['launcher' => $launcher]);

        if ($launcher === null) {
            unset($payload['launcher']);
        }

        $this->actingAs($seller)
            ->post('/seller/keys', $payload)
            ->assertSessionHasErrors(['launcher' => $message]);

        $this->assertSame(0, GamesKeys::query()->count());
    }

    public function test_the_same_code_is_refused_on_another_launcher(): void
    {
        GamesKeys::factory()->onLauncher(Launcher::STEAM)->create(['code' => 'SAME-CODE-1234']);
        $seller = User::factory()->seller()->create();

        foreach (['steam', 'epic', 'gog', 'ea', 'ubisoft'] as $launcher) {
            $this->actingAs($seller)
                ->post('/seller/keys', $this->validKey(['launcher' => $launcher, 'code' => 'same-code 1234']))
                ->assertSessionHasErrors(['code' => 'Cette clé est déjà présente sur la plateforme.']);
        }

        $this->assertSame(1, GamesKeys::query()->count());
    }

    public function test_the_launcher_changes_while_the_key_is_available(): void
    {
        $seller = User::factory()->seller()->create();
        $key = GamesKeys::factory()->forSeller($seller)->create(['price' => 10]);

        $this->actingAs($seller)
            ->patch("/seller/keys/{$key->id}", ['launcher' => 'ea', 'price' => 10, 'promotion' => null])
            ->assertSessionHas('success');

        $this->assertSame(Launcher::EA, $key->refresh()->launcher);
    }

    public function test_the_update_validates_the_launcher(): void
    {
        $seller = User::factory()->seller()->create();
        $key = GamesKeys::factory()->forSeller($seller)->create(['price' => 10]);

        $this->actingAs($seller)
            ->patch("/seller/keys/{$key->id}", ['price' => 10])
            ->assertSessionHasErrors(['launcher' => 'Choisissez le launcher sur lequel la clé s\'active.']);
        $this->actingAs($seller)
            ->patch("/seller/keys/{$key->id}", ['launcher' => 'origin', 'price' => 10])
            ->assertSessionHasErrors('launcher');

        $this->assertSame(Launcher::STEAM, $key->refresh()->launcher);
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

    public function test_the_seller_page_offers_the_closed_list(): void
    {
        $seller = User::factory()->seller()->create();

        $this->actingAs($seller)->get('/seller/keys')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('launchers', Launcher::options()));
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

    public function test_each_offer_of_the_game_page_shows_its_launcher(): void
    {
        $game = Games::factory()->create(['steam_id' => 620]);
        $seller = User::factory()->seller()->create(['name' => 'Vera Vendeuse']);
        $gog = GamesKeys::factory()->forSeller($seller)->onLauncher(Launcher::GOG)->create(['game_id' => $game->id, 'price' => 5]);
        $steam = GamesKeys::factory()->create(['game_id' => $game->id, 'price' => 8]);
        // Pas en vente : son launcher n'est pas proposé.
        GamesKeys::factory()->reserved()->onLauncher(Launcher::EA)->create(['game_id' => $game->id]);

        $this->get(route('games.show', $game))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('game.launchers', [
                    ['value' => 'steam', 'label' => 'Steam'],
                    ['value' => 'gog', 'label' => 'GOG'],
                ])
                ->where('offers.0.id', $gog->id)
                ->where('offers.0.seller', 'Vera Vendeuse')
                ->where('offers.0.launcher', 'gog')
                ->where('offers.0.launcher_label', 'GOG')
                ->where('offers.1.id', $steam->id)
                ->where('offers.1.launcher_label', 'Steam'));
    }

    public function test_the_cart_shows_the_launcher_of_each_key(): void
    {
        $key = GamesKeys::factory()->onLauncher(Launcher::EPIC)->create(['price' => 12]);

        $this->postJson(route('cart.items.store'), ['offer_id' => $key->id])
            ->assertOk()
            ->assertJsonPath('items.0.launcher', 'epic')
            ->assertJsonPath('items.0.launcherLabel', 'Epic Games');

        // Une offre qui n'est plus en vente garde son launcher, pour la reconnaître.
        $key->update(['status' => 'reserved']);

        $this->getJson(route('cart.state'))
            ->assertOk()
            ->assertJsonPath('items.0.available', false)
            ->assertJsonPath('items.0.launcherLabel', 'Epic Games');
    }

    public function test_the_order_and_the_seller_keys_show_the_launcher(): void
    {
        $buyer = User::factory()->create();
        $seller = User::factory()->seller()->create();
        $key = GamesKeys::factory()->sold()->forSeller($seller)->onLauncher(Launcher::UBISOFT)->create();
        $order = $this->paidOrder([[$key, 9.5]], buyer: $buyer);

        $line = $this->props($this->actingAs($buyer)->get(route('profile.orders.show', $order))->assertOk())['order']['lines'][0];
        $this->assertSame('ubisoft', $line['launcher']);
        $this->assertSame('Ubisoft Connect', $line['launcher_label']);

        $row = $this->props($this->actingAs($seller)->get('/seller/keys')->assertOk())['keys']['data'][0];
        $this->assertSame('ubisoft', $row['launcher']);
        $this->assertSame('Ubisoft Connect', $row['launcher_label']);
    }
}
