<?php

namespace Tests\Feature;

use App\Enums\GameKeyStatus;
use App\Enums\Launcher;
use App\Models\Games;
use App\Models\GamesKeys;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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

    public function test_a_seller_adds_a_key_on_their_own_account(): void
    {
        $seller = User::factory()->seller()->create();

        $this->actingAs($seller)
            ->from('/seller/keys')
            ->post('/seller/keys', $this->validKey())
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

    public function test_status_and_owner_cannot_be_forced_at_creation(): void
    {
        $seller = User::factory()->seller()->create();
        $other = User::factory()->seller()->create();

        $this->actingAs($seller)->post('/seller/keys', $this->validKey([
            'status' => 'sold',
            'user_id' => $other->id,
        ]));

        $key = GamesKeys::query()->sole();
        $this->assertSame($seller->id, $key->user_id);
        $this->assertSame(GameKeyStatus::AVAILABLE, $key->status);
    }

    public function test_a_code_already_on_the_platform_is_refused_after_normalization(): void
    {
        GamesKeys::factory()->create(['code' => 'ABCD-1234']);
        $seller = User::factory()->seller()->create();

        foreach (['ABCD-1234', 'abcd-1234', '  Abcd-1234  ', 'ABCD1234', 'ab cd 12 34', 'abcd_1234'] as $code) {
            $this->actingAs($seller)
                ->post('/seller/keys', $this->validKey(['code' => $code]))
                ->assertSessionHasErrors(['code' => 'Cette clé est déjà présente sur la plateforme.']);
        }

        $this->assertSame(1, GamesKeys::query()->count());
    }

    public function test_an_array_code_is_a_validation_error_not_a_crash(): void
    {
        $this->actingAs(User::factory()->seller()->create())
            ->post('/seller/keys', $this->validKey(['code' => ['AAAA']]))
            ->assertSessionHasErrors('code');

        $this->assertSame(0, GamesKeys::query()->count());
    }

    public function test_a_code_made_of_separators_only_is_refused(): void
    {
        $this->actingAs(User::factory()->seller()->create())
            ->post('/seller/keys', $this->validKey(['code' => '- _ -']))
            ->assertSessionHasErrors('code');
    }

    public function test_each_key_tells_if_it_can_change(): void
    {
        $seller = User::factory()->seller()->create();
        $free = GamesKeys::factory()->forSeller($seller)->create();
        $sold = GamesKeys::factory()->sold()->forSeller($seller)->create();
        $attached = GamesKeys::factory()->forSeller($seller)->create();
        $this->pendingOrder([[$attached, 5]]);

        $keys = collect($this->props($this->actingAs($seller)->get('/seller/keys'))['keys']['data'])->keyBy('id');

        $this->assertTrue($keys[$free->id]['can_change']);
        $this->assertFalse($keys[$sold->id]['can_change']);
        $this->assertFalse($keys[$attached->id]['can_change']);
    }

    public function test_the_key_payload_is_validated(): void
    {
        $seller = User::factory()->seller()->create();

        foreach ([
            'game_id' => ['game_id' => 999999],
            'price' => ['price' => 0],
            'promotion' => ['promotion' => 91],
            'code' => ['code' => ''],
        ] as $field => $invalid) {
            $this->actingAs($seller)
                ->post('/seller/keys', $this->validKey($invalid))
                ->assertSessionHasErrors($field);
        }

        $this->actingAs($seller)
            ->post('/seller/keys', $this->validKey(['promotion' => 0]))
            ->assertSessionHasErrors('promotion');
        $this->actingAs($seller)
            ->post('/seller/keys', $this->validKey(['promotion' => 100]))
            ->assertSessionHasErrors(['promotion' => 'La promotion doit être comprise entre 1 et 90 %.']);
        $this->actingAs($seller)
            ->post('/seller/keys', $this->validKey(['price' => 0.01, 'promotion' => null]))
            ->assertSessionHasNoErrors();
    }

    public function test_the_list_only_contains_the_keys_of_the_seller_without_any_code(): void
    {
        $seller = User::factory()->seller()->create();
        $game = Games::factory()->create(['name' => 'Hades', 'image' => 'hades.jpg']);
        $mine = GamesKeys::factory()->forSeller($seller)->create(['game_id' => $game->id, 'price' => 12.5, 'promotion' => 20]);
        GamesKeys::factory()->sold()->forSeller($seller)->create();
        $foreign = GamesKeys::factory()->forSeller(User::factory()->seller()->create())->create();
        $stock = GamesKeys::factory()->create();

        $response = $this->actingAs($seller)->get('/seller/keys')->assertOk();

        $this->assertSame('Seller/Keys/Index', $this->pageName($response));
        $keys = $this->props($response)['keys'];
        $this->assertSame(2, $keys['total']);
        $this->assertNotContains($foreign->id, array_column($keys['data'], 'id'));
        $this->assertNotContains($stock->id, array_column($keys['data'], 'id'));

        $row = collect($keys['data'])->firstWhere('id', $mine->id);
        $this->assertSame(
            ['id', 'game_id', 'game_name', 'game_image', 'launcher', 'launcher_label', 'price', 'promotion', 'status', 'created_at', 'can_change', 'position', 'offers_count'],
            array_keys($row),
        );
        $this->assertSame('Hades', $row['game_name']);
        $this->assertSame('steam', $row['launcher']);
        $this->assertSame('Steam', $row['launcher_label']);
        $this->assertSame(12.5, (float) $row['price']);
        $this->assertSame('available', $row['status']);
        $this->assertNoKeyCodeIn($response, $mine, $foreign);
    }

    public function test_the_list_can_be_filtered_by_status(): void
    {
        $seller = User::factory()->seller()->create();
        GamesKeys::factory()->forSeller($seller)->create();
        $sold = GamesKeys::factory()->sold()->forSeller($seller)->create();

        $props = $this->props($this->actingAs($seller)->get('/seller/keys?status=sold'));

        $this->assertSame([$sold->id], array_column($props['keys']['data'], 'id'));
        $this->assertSame('sold', $props['filters']['status']);

        $this->actingAs($seller)
            ->get('/seller/keys?status=bogus')
            ->assertRedirect('/seller/keys')
            ->assertSessionHas('error')
            ->assertSessionHasNoErrors();
    }

    public function test_an_available_key_can_be_updated(): void
    {
        $seller = User::factory()->seller()->create();
        $key = GamesKeys::factory()->forSeller($seller)->create(['promotion' => 15]);

        $this->actingAs($seller)
            ->patch("/seller/keys/{$key->id}", ['launcher' => 'steam', 'price' => 9.5, 'promotion' => null])
            ->assertSessionHas('success');

        $key->refresh();
        $this->assertSame('9.50', $key->price);
        $this->assertNull($key->promotion);
    }

    public function test_reserved_or_sold_keys_are_locked(): void
    {
        $seller = User::factory()->seller()->create();

        foreach ([GameKeyStatus::RESERVED, GameKeyStatus::SOLD] as $status) {
            $key = GamesKeys::factory()->forSeller($seller)->create(['status' => $status, 'price' => 20]);

            $this->actingAs($seller)
                ->patch("/seller/keys/{$key->id}", ['launcher' => 'epic', 'price' => 1])
                ->assertSessionHas('error');
            $this->actingAs($seller)
                ->delete("/seller/keys/{$key->id}")
                ->assertSessionHas('error');

            $this->assertSame('20.00', $key->refresh()->price);
        }
    }

    public function test_a_key_attached_to_an_order_cannot_be_removed_even_if_still_available(): void
    {
        $seller = User::factory()->seller()->create();
        $key = GamesKeys::factory()->forSeller($seller)->create();
        $order = $this->pendingOrder([[$key, 5]]);

        $this->actingAs($seller)->delete("/seller/keys/{$key->id}")->assertSessionHas('error');

        $this->assertDatabaseHas('products_orders', ['order_id' => $order->id, 'game_key_id' => $key->id]);
    }

    public function test_an_available_key_can_be_withdrawn(): void
    {
        $seller = User::factory()->seller()->create();
        $key = GamesKeys::factory()->forSeller($seller)->create();

        $this->actingAs($seller)->delete("/seller/keys/{$key->id}")->assertSessionHas('success');

        $this->assertModelMissing($key);
    }

    public function test_keys_of_another_seller_or_of_the_stock_cannot_be_touched(): void
    {
        $seller = User::factory()->seller()->create();
        $foreign = GamesKeys::factory()->forSeller(User::factory()->seller()->create())->create(['price' => 20]);
        $stock = GamesKeys::factory()->create(['price' => 20]);

        foreach ([$foreign, $stock] as $key) {
            $this->actingAs($seller)->patch("/seller/keys/{$key->id}", ['price' => 1])->assertForbidden();
            $this->actingAs($seller)->delete("/seller/keys/{$key->id}")->assertForbidden();
            $this->assertSame('20.00', $key->refresh()->price);
        }
    }

    public function test_an_admin_cannot_change_the_key_of_a_seller_through_the_seller_routes(): void
    {
        $key = GamesKeys::factory()->forSeller(User::factory()->seller()->create())->create();

        $this->actingAs(User::factory()->admin()->create())
            ->patch("/seller/keys/{$key->id}", ['price' => 1])
            ->assertForbidden();
    }

    public function test_the_game_search_returns_ten_results_at_most(): void
    {
        foreach (range(1, 12) as $index) {
            Games::factory()->create(['name' => sprintf('Quake %02d', $index)]);
        }
        Games::factory()->create(['name' => 'Doom']);

        $response = $this->actingAs(User::factory()->seller()->create())
            ->getJson('/seller/games/search?q=quake')
            ->assertOk()
            ->assertJsonCount(10);

        $this->assertSame(['id', 'name'], array_keys($response->json(0)));
        $this->assertSame('Quake 01', $response->json('0.name'));
    }

    public function test_the_game_search_takes_percent_literally(): void
    {
        Games::factory()->create(['name' => 'Doom']);

        $this->actingAs(User::factory()->seller()->create())
            ->getJson('/seller/games/search?q='.urlencode('%'))
            ->assertOk()
            ->assertExactJson([]);
    }

    public function test_an_empty_game_search_returns_nothing(): void
    {
        Games::factory()->create();

        $this->actingAs(User::factory()->seller()->create())
            ->getJson('/seller/games/search')
            ->assertOk()
            ->assertExactJson([]);
    }

    public function test_the_list_runs_a_constant_number_of_queries(): void
    {
        $seller = User::factory()->seller()->create();
        GamesKeys::factory()->forSeller($seller)->create();

        $queries = function () use ($seller): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($seller)->get('/seller/keys');
            $count = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $count;
        };

        // Premier passage : le profil vendeur se charge une fois sur l'utilisateur de la session.
        $queries();
        $before = $queries();
        GamesKeys::factory()->count(8)->forSeller($seller)->create();

        $this->assertSame($before, $queries());
    }
}
