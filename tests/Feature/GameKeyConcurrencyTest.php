<?php

namespace Tests\Feature;

use App\Enums\GameKeyStatus;
use App\Models\GamesKeys;
use App\Models\Order;
use App\Models\User;
use App\Services\GameKeyInventory;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsSales;
use Tests\TestCase;

/**
 * Scénario de la review : la page vendeur ou admin est chargée, la vente aboutit,
 * puis l'action arrive avec une clé lue avant la vente.
 */
class GameKeyConcurrencyTest extends TestCase
{
    use BuildsSales, RefreshDatabase;

    private function keySoldBehindTheBack(): array
    {
        $stale = GamesKeys::factory()->forSeller(User::factory()->seller()->create())->create(['price' => 10]);
        $order = $this->paidOrder([[$stale, 10]]);
        DB::table('game_key')->where('id', $stale->id)->update(['status' => GameKeyStatus::SOLD->value]);

        return [$stale, $order];
    }

    public function test_a_stale_key_is_not_withdrawn_once_sold_and_the_database_refuses_to_delete_it(): void
    {
        [$stale, $order] = $this->keySoldBehindTheBack();

        $this->assertFalse(app(GameKeyInventory::class)->withdraw($stale));

        $this->assertModelExists($stale);
        $this->assertDatabaseHas('products_orders', ['order_id' => $order->id, 'game_key_id' => $stale->id]);

        $this->assertFalse(app(GameKeyInventory::class)->update($stale, ['price' => 1]));
        $this->assertSame('10.00', $stale->fresh()->price);

        // Une clé déjà supprimée est un refus, pas un plantage.
        $gone = GamesKeys::factory()->create();
        GamesKeys::query()->whereKey($gone->id)->delete();
        $this->assertFalse(app(GameKeyInventory::class)->withdraw($gone));

        try {
            $stale->game->delete();
            $this->fail('La suppression aurait dû être refusée.');
        } catch (QueryException) {
            $this->assertDatabaseHas('products_orders', ['order_id' => $order->id, 'game_key_id' => $stale->id]);
        }

        $this->expectException(QueryException::class);
        DB::table('game_key')->where('id', $stale->id)->delete();
    }

    public function test_closing_an_account_keeps_sold_keys_and_a_sale_landing_meanwhile_is_a_flash_not_a_500(): void
    {
        $seller = User::factory()->seller()->create();
        [$sold, $soldOrder] = $this->keySoldBehindTheBack();
        $free = GamesKeys::factory()->forSeller($seller)->create();

        $this->actingAs($seller)->delete('/profile', ['password' => 'password'])->assertRedirect('/');
        $this->assertModelMissing($free);
        $this->assertModelExists($sold);
        $this->assertModelExists($soldOrder);

        // La vente arrive entre la vérification de l'historique et la suppression.
        $racing = User::factory()->seller()->create();
        $key = GamesKeys::factory()->forSeller($racing)->create();
        $order = Order::factory()->create();

        User::deleting(fn () => DB::table('products_orders')->insert([
            'order_id' => $order->id,
            'game_key_id' => $key->id,
            'unit_price' => 5,
        ]));

        $this->actingAs($racing)
            ->from('/profile')
            ->delete('/profile', ['password' => 'password'])
            ->assertRedirect('/profile')
            ->assertSessionHas('error', 'Une vente est en cours sur ton compte. Réessaie dans un instant.');

        $this->assertAuthenticatedAs($racing);
        $this->assertModelExists($key);
        $this->assertNotNull($racing->fresh());
    }
}
