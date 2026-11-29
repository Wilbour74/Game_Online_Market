<?php

namespace Tests\Feature;

use App\Enums\GameKeyStatus;
use App\Enums\Launcher;
use App\Models\Games;
use App\Models\GamesKeys;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsSales;
use Tests\TestCase;

class SellerKeysTest extends TestCase
{
    use BuildsSales, RefreshDatabase;

    private function validKey(array $overrides = []): array
    {
        return [
            'game_id' => Games::factory()->create()->id,
            'code' => 'AAAA-BBBB-CCCC',
            'launcher' => 'gog',
            'price' => 19.99,
            'promotion' => 10,
            ...$overrides,
        ];
    }

    public function test_a_seller_adds_a_key_on_their_own_account_and_cannot_force_status_or_owner(): void
    {
        $seller = User::factory()->seller()->create();
        $other = User::factory()->seller()->create();

        $this->actingAs($seller)
            ->from('/seller/keys')
            ->post('/seller/keys', $this->validKey(['status' => 'sold', 'user_id' => $other->id]))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success')
            ->assertRedirect('/seller/keys');

        $key = GamesKeys::query()->sole();
        $this->assertSame($seller->id, $key->user_id);
        $this->assertSame(GameKeyStatus::AVAILABLE, $key->status);
        $this->assertSame('AAAA-BBBB-CCCC', $key->code);
        $this->assertSame('19.99', $key->price);
        $this->assertSame(10, $key->promotion);
        $this->assertSame(Launcher::GOG, $key->launcher);
    }

    public function test_a_code_already_on_the_platform_is_refused_after_normalization(): void
    {
        GamesKeys::factory()->create(['code' => 'ABCD-1234']);
        $seller = User::factory()->seller()->create();

        foreach (['abcd-1234', '  Abcd-1234  ', 'ABCD1234'] as $code) {
            $this->actingAs($seller)
                ->post('/seller/keys', $this->validKey(['code' => $code]))
                ->assertSessionHasErrors(['code' => 'Cette clé est déjà présente sur la plateforme.']);
        }

        $this->assertSame(1, GamesKeys::query()->count());
    }

    public function test_the_key_payload_is_validated(): void
    {
        $seller = User::factory()->seller()->create();

        foreach ([['price' => 0], ['code' => ''], ['code' => ['AAAA']]] as $invalid) {
            $this->actingAs($seller)
                ->post('/seller/keys', $this->validKey($invalid))
                ->assertSessionHasErrors(array_key_first($invalid));
        }

        foreach ([0, 91, 100] as $promotion) {
            $this->actingAs($seller)
                ->post('/seller/keys', $this->validKey(['promotion' => $promotion]))
                ->assertSessionHasErrors('promotion');
        }

        // Prix payé sous le minimum Stripe (0,50 €) : 0,60 € avec 20 % donne 0,48 €.
        $this->actingAs($seller)
            ->post('/seller/keys', $this->validKey(['price' => 0.60, 'promotion' => 20]))
            ->assertSessionHasErrors('price');

        $this->assertSame(0, GamesKeys::query()->count());
    }

    public function test_the_list_only_contains_the_keys_of_the_seller_without_any_code_and_can_be_filtered(): void
    {
        $seller = User::factory()->seller()->create();
        $game = Games::factory()->create(['name' => 'Hades']);
        $mine = GamesKeys::factory()->forSeller($seller)->create(['game_id' => $game->id, 'price' => 12.5]);
        $sold = GamesKeys::factory()->sold()->forSeller($seller)->create();
        $foreign = GamesKeys::factory()->forSeller(User::factory()->seller()->create())->create();
        $stock = GamesKeys::factory()->create();
        $attached = GamesKeys::factory()->forSeller($seller)->create();
        $this->pendingOrder([[$attached, 5]]);

        $response = $this->actingAs($seller)->get('/seller/keys')->assertOk();

        $keys = $this->props($response)['keys'];
        $this->assertSame(3, $keys['total']);
        $this->assertNotContains($foreign->id, array_column($keys['data'], 'id'));
        $this->assertNotContains($stock->id, array_column($keys['data'], 'id'));
        $rows = collect($keys['data'])->keyBy('id');
        $this->assertTrue($rows[$mine->id]['can_change']);
        $this->assertFalse($rows[$sold->id]['can_change']);
        $this->assertFalse($rows[$attached->id]['can_change']);
        $this->assertNoKeyCodeIn($response, $mine, $foreign);

        $props = $this->props($this->actingAs($seller)->get('/seller/keys?status=sold'));
        $this->assertSame([$sold->id], array_column($props['keys']['data'], 'id'));
    }

    public function test_an_available_key_can_be_updated_and_withdrawn(): void
    {
        $seller = User::factory()->seller()->create();
        $key = GamesKeys::factory()->forSeller($seller)->create(['promotion' => 15]);

        $this->actingAs($seller)
            ->patch("/seller/keys/{$key->id}", ['launcher' => 'steam', 'price' => 9.5, 'promotion' => null])
            ->assertSessionHas('success');

        $key->refresh();
        $this->assertSame('9.50', $key->price);
        $this->assertNull($key->promotion);

        $this->actingAs($seller)->delete("/seller/keys/{$key->id}")->assertSessionHas('success');
        $this->assertModelMissing($key);
    }

    public function test_reserved_sold_or_ordered_keys_are_locked(): void
    {
        $seller = User::factory()->seller()->create();
        $ordered = GamesKeys::factory()->forSeller($seller)->create(['price' => 20]);
        $order = $this->pendingOrder([[$ordered, 5]]);
        $locked = [
            GamesKeys::factory()->forSeller($seller)->create(['status' => GameKeyStatus::RESERVED, 'price' => 20]),
            GamesKeys::factory()->forSeller($seller)->create(['status' => GameKeyStatus::SOLD, 'price' => 20]),
            $ordered,
        ];

        foreach ($locked as $key) {
            $this->actingAs($seller)
                ->patch("/seller/keys/{$key->id}", ['launcher' => 'epic', 'price' => 1])
                ->assertSessionHas('error');
            $this->actingAs($seller)->delete("/seller/keys/{$key->id}")->assertSessionHas('error');

            $this->assertSame('20.00', $key->refresh()->price);
        }

        $this->assertDatabaseHas('products_orders', ['order_id' => $order->id, 'game_key_id' => $ordered->id]);
    }

    public function test_keys_of_another_seller_or_of_the_stock_cannot_be_touched_even_by_an_admin(): void
    {
        $seller = User::factory()->seller()->create();
        $foreign = GamesKeys::factory()->forSeller(User::factory()->seller()->create())->create(['price' => 20]);
        $stock = GamesKeys::factory()->create(['price' => 20]);

        foreach ([$foreign, $stock] as $key) {
            $this->actingAs($seller)->patch("/seller/keys/{$key->id}", ['price' => 1])->assertForbidden();
            $this->actingAs($seller)->delete("/seller/keys/{$key->id}")->assertForbidden();
            $this->assertSame('20.00', $key->refresh()->price);
        }

        $this->actingAs(User::factory()->admin()->create())
            ->patch("/seller/keys/{$foreign->id}", ['price' => 1])
            ->assertForbidden();
    }

    public function test_the_game_search_returns_ten_results_at_most_and_takes_percent_literally(): void
    {
        foreach (range(1, 12) as $index) {
            Games::factory()->create(['name' => sprintf('Quake %02d', $index)]);
        }
        $seller = User::factory()->seller()->create();

        $this->actingAs($seller)->getJson('/seller/games/search?q=quake')->assertOk()->assertJsonCount(10);
        $this->actingAs($seller)->getJson('/seller/games/search?q='.urlencode('%'))->assertOk()->assertExactJson([]);
    }

    public function test_an_admin_cannot_sell_and_every_page_forbids_framing(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post('/seller/keys', $this->validKey())->assertForbidden();
        $this->assertSame(0, GamesKeys::query()->count());

        $response = $this->actingAs($admin)->get('/admin');
        $this->assertSame('DENY', $response->headers->get('X-Frame-Options'));
        $this->assertSame("frame-ancestors 'none'", $response->headers->get('Content-Security-Policy'));
    }
}
