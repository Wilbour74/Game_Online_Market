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

        // Les clés d'un autre vendeur et les commandes impayées ne comptent pas ; le statut des clés ne dépend pas de la période.
        $this->assertSame(
            [['status' => 'available', 'count' => 2], ['status' => 'reserved', 'count' => 1], ['status' => 'sold', 'count' => 4]],
            $props['keys_by_status'],
        );
        $longer = $this->stats('?period=90');
        $this->assertEquals(135.0, $longer['summary']['revenue']);
        $this->assertEquals($props['keys_by_status'], $longer['keys_by_status']);

        $top = $props['top_games'][0];
        $this->assertSame('Celeste', $top['name']);
        $this->assertSame(2, $top['units_sold']);
        $this->assertEquals(30.0, $top['revenue']);
    }

    public function test_a_refunded_key_leaves_the_sales_and_unpaid_or_foreign_orders_do_not_count(): void
    {
        $this->pendingOrder([[$this->soldKey(), 50]]);
        $this->paidOrder([[$this->soldKey(seller: User::factory()->seller()->create()), 50]]);
        $this->assertFalse($this->stats()['has_sales']);

        $refunded = $this->soldKey();
        $order = $this->paidOrder([[$refunded, 5], [$this->soldKey(), 5]], now()->subDay());
        KeyReport::factory()->withStatus(KeyReportStatus::REFUNDED)->create([
            'order_id' => $order->id,
            'game_key_id' => $refunded->id,
            'seller_id' => $this->seller->id,
        ]);

        $stats = $this->stats();
        $this->assertSame(1, $stats['summary']['keys_sold']);
        $this->assertEquals(5.0, $stats['summary']['revenue']);
        $this->assertSame(['status' => 'sold', 'count' => 2], collect($stats['keys_by_status'])->firstWhere('status', 'sold'));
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

        // Bornes en jours entiers.
        $this->paidOrder([[$this->soldKey(), 7]], CarbonImmutable::parse('2026-10-29 00:00:00'));
        $this->paidOrder([[$this->soldKey(), 1000]], CarbonImmutable::parse('2026-10-28 23:59:59'));
        $this->assertEquals(42.0, $this->stats('?period=7')['summary']['revenue']);
    }

    public function test_the_period_is_validated_and_the_page_never_exposes_a_key_code(): void
    {
        $key = $this->soldKey();
        $this->paidOrder([[$key, 5]]);
        $this->assertNoKeyCodeIn($this->actingAs($this->seller)->get('/seller/stats'), $key);

        foreach (['14', 'abc'] as $period) {
            $this->actingAs($this->seller)
                ->get("/seller/stats?period={$period}")
                ->assertRedirect('/seller/stats')
                ->assertSessionHas('error', 'La période doit être de 7, 30 ou 90 jours.')
                ->assertSessionHasNoErrors();
        }

        $this->assertSame(30, $this->stats()['period']);
    }
}
