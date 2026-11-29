<?php

namespace Tests\Feature;

use App\Enums\KeyReportStatus;
use App\Models\Games;
use App\Models\GamesKeys;
use App\Models\KeyReport;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Support\BuildsSales;
use Tests\TestCase;

class SellerStatsTest extends TestCase
{
    use BuildsSales, RefreshDatabase;

    private User $seller;

    private Games $bestseller;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-11-04 12:00:00');
        CarbonImmutable::setTestNow('2026-11-04 12:00:00');

        $this->seller = User::factory()->seller()->create();
        $this->bestseller = Games::factory()->create(['name' => 'Celeste']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    private function soldKey(?Games $game = null, ?User $seller = null, float $price = 99): GamesKeys
    {
        return GamesKeys::factory()->sold()->forSeller($seller ?? $this->seller)->create([
            'game_id' => ($game ?? Games::factory()->create())->id,
            'price' => $price,
        ]);
    }

    private function stats(string $query = ''): array
    {
        return $this->props($this->actingAs($this->seller)->get("/seller/stats{$query}")->assertOk());
    }

    /**
     * 30 jours : deux commandes, 3 clés du vendeur pour 35 €.
     * 90 jours : une commande de plus, à 100 €.
     */
    private function seedSales(): void
    {
        $otherSeller = User::factory()->seller()->create();

        $this->paidOrder([
            [$this->soldKey($this->bestseller), 19.99],
            [$this->soldKey($this->bestseller), 10.01],
            [$this->soldKey(seller: $otherSeller), 50],
        ], now()->subDays(2));
        $this->paidOrder([[$this->soldKey(), 5]], now());
        $this->paidOrder([[$this->soldKey(), 100]], now()->subDays(40));

        $this->pendingOrder([[GamesKeys::factory()->reserved()->forSeller($this->seller)->create(), 33]]);
        GamesKeys::factory()->count(2)->forSeller($this->seller)->create();
    }

    public function test_summary_counts_paid_lines_of_the_seller_at_the_paid_price(): void
    {
        $this->seedSales();

        $props = $this->stats();

        $this->assertSame(30, $props['period']);
        $this->assertTrue($props['has_sales']);
        $this->assertEquals([
            'revenue' => 35.0,
            'keys_sold' => 3,
            'keys_available' => 2,
            'average_basket' => 17.5,
        ], $props['summary']);
    }

    public function test_the_period_changes_sales_but_not_the_key_snapshot(): void
    {
        $this->seedSales();

        $props = $this->stats('?period=90');

        $this->assertSame(90, $props['period']);
        $this->assertEquals(135.0, $props['summary']['revenue']);
        $this->assertSame(4, $props['summary']['keys_sold']);
        $this->assertEquals(45.0, $props['summary']['average_basket']);

        $short = $this->stats('?period=7');
        $this->assertEquals(35.0, $short['summary']['revenue']);
        $this->assertEquals($props['keys_by_status'], $short['keys_by_status']);
    }

    public function test_the_series_has_one_point_per_day_even_at_zero(): void
    {
        $this->seedSales();

        foreach ([7, 30, 90] as $period) {
            $series = $this->stats("?period={$period}")['revenue_series'];

            $this->assertCount($period, $series);
            $this->assertSame(now()->subDays($period - 1)->toDateString(), $series[0]['date']);
            $this->assertSame('2026-11-04', $series[$period - 1]['date']);
        }

        $series = collect($this->stats()['revenue_series'])->keyBy('date');
        $this->assertEquals(30.0, $series['2026-11-02']['revenue']);
        $this->assertEquals(5.0, $series['2026-11-04']['revenue']);
        $this->assertEquals(0.0, $series['2026-11-03']['revenue']);
        $this->assertEquals(35.0, $series->sum('revenue'));
    }

    public function test_the_period_bounds_are_whole_days(): void
    {
        $this->paidOrder([[$this->soldKey(), 7]], CarbonImmutable::parse('2026-10-29 00:00:00'));
        $this->paidOrder([[$this->soldKey(), 1000]], CarbonImmutable::parse('2026-10-28 23:59:59'));

        $this->assertEquals(7.0, $this->stats('?period=7')['summary']['revenue']);
    }

    public function test_keys_by_status_is_a_snapshot_of_all_the_seller_keys(): void
    {
        $this->seedSales();
        GamesKeys::factory()->count(5)->forSeller(User::factory()->seller()->create())->create();

        $this->assertSame([
            ['status' => 'available', 'count' => 2],
            ['status' => 'reserved', 'count' => 1],
            ['status' => 'sold', 'count' => 4],
        ], $this->stats()['keys_by_status']);
    }

    public function test_a_refunded_key_is_not_counted_as_sold_in_keys_by_status(): void
    {
        $refunded = $this->soldKey();
        $order = $this->paidOrder([[$refunded, 5], [$this->soldKey(), 5]], now()->subDay());
        KeyReport::factory()->withStatus(KeyReportStatus::REFUNDED)->create([
            'order_id' => $order->id,
            'game_key_id' => $refunded->id,
            'seller_id' => $this->seller->id,
        ]);

        $stats = $this->stats();

        $this->assertSame(1, $stats['summary']['keys_sold']);
        $this->assertSame(['status' => 'sold', 'count' => 1], collect($stats['keys_by_status'])->firstWhere('status', 'sold'));
    }

    public function test_top_games_are_ordered_and_limited_to_five(): void
    {
        $this->seedSales();
        foreach (range(1, 5) as $index) {
            $this->paidOrder([[$this->soldKey(), 1]], now()->subDay());
        }

        $top = $this->stats()['top_games'];

        $this->assertCount(5, $top);
        $this->assertSame(['game_id', 'name', 'units_sold', 'revenue'], array_keys($top[0]));
        $this->assertSame($this->bestseller->id, $top[0]['game_id']);
        $this->assertSame('Celeste', $top[0]['name']);
        $this->assertSame(2, $top[0]['units_sold']);
        $this->assertEquals(30.0, $top[0]['revenue']);
    }

    public function test_unpaid_orders_and_other_sellers_do_not_count(): void
    {
        $this->pendingOrder([[$this->soldKey(), 50]]);
        $this->paidOrder([[$this->soldKey(seller: User::factory()->seller()->create()), 50]]);

        $props = $this->stats();

        $this->assertFalse($props['has_sales']);
        $this->assertEquals(0, $props['summary']['revenue']);
        $this->assertEquals(0, $props['summary']['average_basket']);
        $this->assertSame([], $props['top_games']);
    }

    public function test_a_sale_outside_the_period_gives_the_empty_state(): void
    {
        $this->paidOrder([[$this->soldKey(), 50]], now()->subDays(10));

        $this->assertFalse($this->stats('?period=7')['has_sales']);
        $this->assertTrue($this->stats('?period=30')['has_sales']);
    }

    public function test_a_seller_only_sees_their_own_statistics_without_key_codes(): void
    {
        $key = $this->soldKey();
        $this->paidOrder([[$key, 5]]);

        $response = $this->actingAs($this->seller)->get('/seller/stats');

        $this->assertSame('Seller/Stats', $this->pageName($response));
        $this->assertNoKeyCodeIn($response, $key);
    }

    public function test_the_period_is_validated(): void
    {
        foreach (['14', '0', 'abc', '30.5'] as $period) {
            $this->actingAs($this->seller)
                ->get("/seller/stats?period={$period}")
                ->assertRedirect('/seller/stats')
                ->assertSessionHas('error', 'La période doit être de 7, 30 ou 90 jours.')
                ->assertSessionHasNoErrors();
        }

        $this->actingAs($this->seller)->get('/seller/stats?period[]=7')->assertSessionHas('error');
        $this->assertSame(30, $this->stats()['period']);
        $this->assertSame(30, $this->stats('?period=')['period']);
    }
}
