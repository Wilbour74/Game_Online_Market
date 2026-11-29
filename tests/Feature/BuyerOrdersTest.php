<?php

namespace Tests\Feature;

use App\Enums\KeyReportStatus;
use App\Models\Games;
use App\Models\GamesKeys;
use App\Models\KeyReport;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsSales;
use Tests\TestCase;

class BuyerOrdersTest extends TestCase
{
    use BuildsSales, RefreshDatabase;

    public function test_orders_are_listed_from_newest_to_oldest_with_the_contract_fields(): void
    {
        $buyer = User::factory()->create();
        $key = GamesKeys::factory()->sold()->create();
        $old = $this->paidOrder([[$key, 12.5]], now()->subDays(3), $buyer);
        $recent = $this->paidOrder([[GamesKeys::factory()->sold()->create(), 8], [GamesKeys::factory()->sold()->create(), 2]], now(), $buyer);

        $response = $this->actingAs($buyer)->get('/profile/orders')->assertOk();

        $this->assertSame('Profile/Orders/Index', $this->pageName($response));
        $orders = $this->props($response)['orders'];
        $this->assertSame([$recent->id, $old->id], array_column($orders['data'], 'id'));
        $this->assertSame(
            ['id', 'created_at', 'paid_at', 'total_price', 'status', 'items_count'],
            array_keys($orders['data'][0]),
        );
        $this->assertSame(10.0, (float) $orders['data'][0]['total_price']);
        $this->assertSame(2, $orders['data'][0]['items_count']);
        $this->assertSame('paid', $orders['data'][0]['status']);
        $this->assertArrayHasKey('links', $orders);
        $this->assertArrayHasKey('last_page', $orders);
    }

    public function test_orders_can_be_filtered_by_status_and_the_query_string_is_kept(): void
    {
        $buyer = User::factory()->create();
        $this->paidOrder([[GamesKeys::factory()->sold()->create(), 5]], now(), $buyer);
        $pending = $this->pendingOrder([[GamesKeys::factory()->reserved()->create(), 5]], $buyer);
        Order::factory()->count(11)->create(['user_id' => $buyer->id]);

        $props = $this->props($this->actingAs($buyer)->get('/profile/orders?status=awaiting%20payment'));

        $this->assertSame('awaiting payment', $props['filters']['status']);
        $this->assertSame(12, $props['orders']['total']);
        $this->assertContains($pending->id, array_column(
            $this->props($this->actingAs($buyer)->get('/profile/orders?status=awaiting%20payment&page=2'))['orders']['data'],
            'id',
        ));
        $this->assertStringContainsString('status=awaiting', $props['orders']['next_page_url']);
    }

    public function test_an_unknown_status_is_refused(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/profile/orders?status=shipped')
            ->assertRedirect('/profile/orders')
            ->assertSessionHas('error')
            ->assertSessionHasNoErrors();
    }

    public function test_a_buyer_only_sees_their_own_orders(): void
    {
        $buyer = User::factory()->create();
        $other = $this->paidOrder([[GamesKeys::factory()->sold()->create(), 5]]);

        $props = $this->props($this->actingAs($buyer)->get('/profile/orders'));

        $this->assertNotContains($other->id, array_column($props['orders']['data'], 'id'));
        $this->assertSame(0, $props['orders']['total']);
    }

    public function test_opening_the_order_of_someone_else_is_forbidden(): void
    {
        $other = $this->paidOrder([[GamesKeys::factory()->sold()->create(), 5]]);

        $this->actingAs(User::factory()->create())->get("/profile/orders/{$other->id}")->assertForbidden();
        $this->actingAs(User::factory()->admin()->create())->get("/profile/orders/{$other->id}")->assertForbidden();
    }

    public function test_the_code_is_visible_on_a_paid_order(): void
    {
        $buyer = User::factory()->create();
        $seller = User::factory()->seller()->create(['name' => 'Vera Vendeuse']);
        $seller->sellerProfile->update(['pseudo' => 'VeraKeys']);
        $game = Games::factory()->create(['name' => 'Portal', 'image' => 'portal.jpg']);
        $key = GamesKeys::factory()->sold()->forSeller($seller)->create(['game_id' => $game->id, 'price' => 30]);
        $order = $this->paidOrder([[$key, 24.5]], now(), $buyer);

        $response = $this->actingAs($buyer)->get("/profile/orders/{$order->id}")->assertOk();

        $this->assertSame('Profile/Orders/Show', $this->pageName($response));
        $payload = $this->props($response)['order'];
        $this->assertSame(['id', 'created_at', 'paid_at', 'expires_at', 'withdrawal_waived_at', 'total_price', 'service_fee', 'refunded_total', 'status', 'seller_ratings', 'guarantee', 'lines'], array_keys($payload));
        $line = $payload['lines'][0];
        $this->assertSame(['id', 'game_key_id', 'game_name', 'game_image', 'unit_price', 'seller_name', 'launcher', 'launcher_label', 'code', 'refunded_amount', 'can_report', 'report_url', 'report'], array_keys($line));
        $this->assertSame('Portal', $line['game_name']);
        $this->assertSame('portal.jpg', $line['game_image']);
        $this->assertSame(24.5, (float) $line['unit_price']);
        // Le pseudo, jamais le nom du compte.
        $this->assertSame('VeraKeys', $line['seller_name']);
        $this->assertSame($key->code, $line['code']);
    }

    public function test_a_refunded_key_exposes_its_refunded_amount_and_the_order_the_total(): void
    {
        $buyer = User::factory()->create();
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

    public function test_the_order_detail_exposes_the_withdrawal_waiver_date_only_when_one_was_accepted(): void
    {
        $buyer = User::factory()->create();
        $legacy = Order::factory()->paid()->create(['user_id' => $buyer->id]);
        $waived = Order::factory()->paid()->create([
            'user_id' => $buyer->id,
            'withdrawal_waived_at' => '2026-11-28 10:15:00',
            'withdrawal_waiver_version' => '2026-11-28',
        ]);

        $this->assertNull($this->props($this->actingAs($buyer)->get("/profile/orders/{$legacy->id}"))['order']['withdrawal_waived_at']);
        $this->assertStringStartsWith(
            '2026-11-28T10:15:00',
            $this->props($this->actingAs($buyer)->get("/profile/orders/{$waived->id}"))['order']['withdrawal_waived_at'],
        );
    }

    public function test_an_admin_reads_the_code_of_their_own_paid_order_only(): void
    {
        $admin = User::factory()->admin()->create();
        $key = GamesKeys::factory()->sold()->create();
        $own = $this->paidOrder([[$key, 5]], now(), $admin);
        $foreign = $this->paidOrder([[GamesKeys::factory()->sold()->create(), 5]]);

        $props = $this->props($this->actingAs($admin)->get("/profile/orders/{$own->id}"));

        $this->assertSame($key->code, $props['order']['lines'][0]['code']);
        $this->actingAs($admin)->get("/profile/orders/{$foreign->id}")->assertForbidden();
    }

    public function test_the_code_is_hidden_until_the_order_is_paid(): void
    {
        $buyer = User::factory()->create();
        $key = GamesKeys::factory()->reserved()->create();
        $order = $this->pendingOrder([[$key, 15]], $buyer);

        $response = $this->actingAs($buyer)->get("/profile/orders/{$order->id}")->assertOk();

        $line = $this->props($response)['order']['lines'][0];
        $this->assertNull($line['code']);
        $this->assertStringNotContainsString($key->code, $response->getContent());
    }

    public function test_stock_keys_are_sold_by_ggdeals(): void
    {
        $buyer = User::factory()->create();
        $order = $this->paidOrder([[GamesKeys::factory()->sold()->create(), 5]], now(), $buyer);

        $props = $this->props($this->actingAs($buyer)->get("/profile/orders/{$order->id}"));

        $this->assertSame('ggdeals', $props['order']['lines'][0]['seller_name']);
    }

    public function test_the_order_detail_runs_a_constant_number_of_queries(): void
    {
        $buyer = User::factory()->create();
        $small = $this->paidOrder([[GamesKeys::factory()->sold()->forSeller(User::factory()->create())->create(), 5]], now(), $buyer);
        $large = $this->paidOrder(
            GamesKeys::factory()->count(6)->sold()->forSeller(User::factory()->create())->create()
                ->map(fn (GamesKeys $key): array => [$key, 5.0])->all(),
            now(),
            $buyer,
        );

        $this->assertSame(
            $this->countQueries(fn () => $this->actingAs($buyer)->get("/profile/orders/{$small->id}")),
            $this->countQueries(fn () => $this->actingAs($buyer)->get("/profile/orders/{$large->id}")),
        );
    }

    private function countQueries(callable $callback): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $callback();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    }
}
