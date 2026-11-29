<?php

namespace Tests\Feature;

use App\Enums\KeyReportStatus;
use App\Models\Games;
use App\Models\GamesKeys;
use App\Models\KeyReport;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsSales;
use Tests\TestCase;

class BuyerOrdersTest extends TestCase
{
    use BuildsSales, RefreshDatabase;

    public function test_a_buyer_lists_only_their_own_orders_newest_first_and_can_filter_them(): void
    {
        $buyer = User::factory()->create();
        $old = $this->paidOrder([[GamesKeys::factory()->sold()->create(), 12.5]], now()->subDays(3), $buyer);
        $recent = $this->paidOrder([[GamesKeys::factory()->sold()->create(), 8], [GamesKeys::factory()->sold()->create(), 2]], now(), $buyer);
        $pending = $this->pendingOrder([[GamesKeys::factory()->reserved()->create(), 5]], $buyer);
        $other = $this->paidOrder([[GamesKeys::factory()->sold()->create(), 5]]);

        $orders = $this->props($this->actingAs($buyer)->get('/profile/orders')->assertOk())['orders'];
        $ids = array_column($orders['data'], 'id');
        $this->assertNotContains($other->id, $ids);
        $this->assertSame([$recent->id, $old->id], array_slice(array_values(array_diff($ids, [$pending->id])), 0, 2));
        $this->assertSame(3, $orders['total']);

        $filtered = $this->props($this->actingAs($buyer)->get('/profile/orders?status=awaiting%20payment'))['orders'];
        $this->assertSame([$pending->id], array_column($filtered['data'], 'id'));

        $this->actingAs($buyer)->get('/profile/orders?status=shipped')
            ->assertRedirect('/profile/orders')
            ->assertSessionHas('error');
    }

    public function test_an_order_is_private_to_its_buyer(): void
    {
        $other = $this->paidOrder([[GamesKeys::factory()->sold()->create(), 5]]);

        $this->actingAs(User::factory()->create())->get("/profile/orders/{$other->id}")->assertForbidden();
        $this->actingAs(User::factory()->admin()->create())->get("/profile/orders/{$other->id}")->assertForbidden();
    }

    public function test_the_code_is_visible_on_a_paid_order_with_the_seller_pseudo(): void
    {
        $buyer = User::factory()->create();
        $seller = User::factory()->seller()->create(['name' => 'Vera Vendeuse']);
        $seller->sellerProfile->update(['pseudo' => 'VeraKeys']);
        $game = Games::factory()->create(['name' => 'Portal']);
        $key = GamesKeys::factory()->sold()->forSeller($seller)->create(['game_id' => $game->id, 'price' => 30]);
        $stock = GamesKeys::factory()->sold()->create();
        $order = $this->paidOrder([[$key, 24.5], [$stock, 5]], now(), $buyer);
        $order->update(['withdrawal_waived_at' => '2026-11-28 10:15:00']);

        $response = $this->actingAs($buyer)->get("/profile/orders/{$order->id}")->assertOk();

        $payload = $this->props($response)['order'];
        $lines = collect($payload['lines'])->keyBy('game_key_id');
        $this->assertSame($key->code, $lines[$key->id]['code']);
        $this->assertSame(24.5, (float) $lines[$key->id]['unit_price']);
        // Le pseudo, jamais le nom du compte ; stock ggdeals sans vendeur.
        $this->assertSame('VeraKeys', $lines[$key->id]['seller_name']);
        $this->assertSame('ggdeals', $lines[$stock->id]['seller_name']);
        $this->assertStringNotContainsString('Vendeuse', $response->getContent());
        $this->assertStringStartsWith('2026-11-28T10:15:00', $payload['withdrawal_waived_at']);

        // Un administrateur lit le code de sa propre commande payée, comme tout acheteur.
        $admin = User::factory()->admin()->create();
        $own = $this->paidOrder([[GamesKeys::factory()->sold()->create(), 5]], now(), $admin);
        $this->assertNotNull($this->props($this->actingAs($admin)->get("/profile/orders/{$own->id}"))['order']['lines'][0]['code']);
    }

    public function test_the_code_is_hidden_until_paid_and_after_a_refund(): void
    {
        $buyer = User::factory()->create();
        $reserved = GamesKeys::factory()->reserved()->create();
        $pending = $this->pendingOrder([[$reserved, 15]], $buyer);

        $response = $this->actingAs($buyer)->get("/profile/orders/{$pending->id}")->assertOk();
        $this->assertNull($this->props($response)['order']['lines'][0]['code']);
        $this->assertStringNotContainsString($reserved->code, $response->getContent());

        $refunded = GamesKeys::factory()->sold()->create();
        $kept = GamesKeys::factory()->sold()->create();
        $order = $this->paidOrder([[$refunded, 10], [$kept, 5]], now(), $buyer);
        KeyReport::factory()->withStatus(KeyReportStatus::REFUNDED)->create([
            'order_id' => $order->id,
            'game_key_id' => $refunded->id,
            'buyer_id' => $buyer->id,
            'seller_id' => $refunded->user_id,
        ]);

        $payload = $this->props($this->actingAs($buyer)->get("/profile/orders/{$order->id}"))['order'];
        $lines = collect($payload['lines'])->keyBy('game_key_id');

        $this->assertNull($lines[$refunded->id]['code']);
        $this->assertSame(10.0, (float) $lines[$refunded->id]['refunded_amount']);
        $this->assertNull($lines[$kept->id]['refunded_amount']);
        $this->assertSame(10.0, (float) $payload['refunded_total']);
    }
}
