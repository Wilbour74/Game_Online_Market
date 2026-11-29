<?php

namespace Tests\Feature;

use App\Enums\KeyReportStatus;
use App\Models\Games;
use App\Models\GamesKeys;
use App\Models\GameType;
use App\Models\KeyReport;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Support\BuildsSales;
use Tests\TestCase;

class AdminDashboardTest extends TestCase
{
    use BuildsSales, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-11-04 12:00:00');
        CarbonImmutable::setTestNow('2026-11-04 12:00:00');

        $this->admin = User::factory()->admin()->create();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    private function dashboard(string $query = ''): array
    {
        return $this->props($this->actingAs($this->admin)->get("/admin{$query}")->assertOk());
    }

    /**
     * @param  list<string>  $genres
     */
    private function gameWithGenres(array $genres): Games
    {
        $game = Games::factory()->create();

        foreach ($genres as $genre) {
            $game->types()->attach(
                GameType::query()->firstOrCreate(['name' => $genre], ['slug' => str($genre)->slug()])->id,
            );
        }

        return $game;
    }

    private function sold(?Games $game = null, ?User $seller = null): GamesKeys
    {
        return GamesKeys::factory()->sold()->create([
            'game_id' => ($game ?? Games::factory()->create())->id,
            'user_id' => $seller?->id,
        ]);
    }

    public function test_summary_follows_the_definitions_of_the_contract(): void
    {
        $seller = User::factory()->seller()->create();
        User::factory()->seller()->create(['anonymized_at' => now()]);
        User::factory()->create(['anonymized_at' => now()]);
        $buyer = User::factory()->create();

        // Les frais de service ne comptent que sur les commandes payées de la période,
        // et ne changent pas le volume de ventes.
        $this->paidOrder([[$this->sold(seller: $seller), 20], [$this->sold(), 10.5]], now()->subDays(2), $buyer)
            ->update(['service_fee' => 1.53, 'total_price' => 32.03]);
        $this->paidOrder([[$this->sold(), 100]], now()->subDays(40), $buyer)
            ->update(['service_fee' => 5, 'total_price' => 105]);
        $this->pendingOrder([[GamesKeys::factory()->reserved()->create(), 7]], $buyer)
            ->update(['service_fee' => 0.35, 'total_price' => 7.35]);
        GamesKeys::factory()->count(2)->create();

        $props = $this->dashboard();

        $this->assertSame(30, $props['period']);
        $this->assertTrue($props['has_sales']);
        $this->assertEquals([
            'sales_volume' => 30.5,
            'service_fees' => 1.53,
            'orders_count' => 2,
            'users_count' => 3,
            'sellers_count' => 1,
            'keys_available' => 2,
            'keys_sold' => 3,
        ], $props['summary']);
        $this->assertSame([
            ['status' => 'paid', 'count' => 1],
            ['status' => 'awaiting payment', 'count' => 1],
            ['status' => 'expired', 'count' => 0],
        ], $props['orders_by_status']);

        $longer = $this->dashboard('?period=90');
        $this->assertEquals(130.5, $longer['summary']['sales_volume']);
        $this->assertEquals(6.53, $longer['summary']['service_fees']);
        $this->assertSame(3, $longer['summary']['orders_count']);
    }

    public function test_each_sale_counts_for_its_lowest_genre_and_the_sum_equals_the_volume(): void
    {
        $action = $this->gameWithGenres(['Action']);
        $mixed = $this->gameWithGenres(['Action', 'RPG']);
        $rpg = $this->gameWithGenres(['RPG']);
        $none = $this->gameWithGenres([]);

        $this->paidOrder([
            [$this->sold($action), 10],
            [$this->sold($mixed), 20.10],
            [$this->sold($rpg), 5],
            [$this->sold($none), 3.33],
        ]);

        $props = $this->dashboard();

        $this->assertEquals([
            ['name' => 'Action', 'revenue' => 30.10],
            ['name' => 'RPG', 'revenue' => 5.0],
            ['name' => 'Autres', 'revenue' => 3.33],
        ], $props['sales_by_genre']);
        $this->assertEquals(
            $props['summary']['sales_volume'],
            round(collect($props['sales_by_genre'])->sum('revenue'), 2),
        );
    }

    public function test_top_sellers_excludes_the_ggdeals_stock(): void
    {
        $first = User::factory()->seller()->create(['name' => 'Premier']);
        $second = User::factory()->seller()->create(['name' => 'Second']);

        $this->paidOrder([
            [$this->sold(seller: $first), 40],
            [$this->sold(seller: $first), 10],
            [$this->sold(seller: $second), 20],
            [$this->sold(), 500],
        ]);

        $this->assertEquals([
            ['seller_id' => $first->id, 'name' => 'Premier', 'units_sold' => 2, 'revenue' => 50.0],
            ['seller_id' => $second->id, 'name' => 'Second', 'units_sold' => 1, 'revenue' => 20.0],
        ], $this->dashboard()['top_sellers']);
    }

    public function test_the_series_has_one_point_per_day_and_the_period_is_validated(): void
    {
        $key = $this->sold();
        $this->paidOrder([[$key, 20], [$this->sold(), 0.5]], now()->subDays(2));
        $this->paidOrder([[$this->sold(), 5.25]], now());

        $response = $this->actingAs($this->admin)->get('/admin?period=7')->assertOk();
        $props = $this->props($response);

        $this->assertSame('Admin/Dashboard', $this->pageName($response));
        $this->assertCount(7, $props['sales_series']);
        $this->assertEquals(25.75, collect($props['sales_series'])->sum('revenue'));
        $this->assertNoKeyCodeIn($response, $key);

        $this->actingAs($this->admin)->get('/admin?period=365')
            ->assertRedirect('/admin')
            ->assertSessionHas('error');
    }

    public function test_the_empty_state_has_no_sales(): void
    {
        $this->pendingOrder([[GamesKeys::factory()->reserved()->create(), 7]]);
        $this->paidOrder([[$this->sold(), 7]], now()->subDays(50));

        $props = $this->dashboard();

        $this->assertFalse($props['has_sales']);
        $this->assertEquals(0, $props['summary']['sales_volume']);
        $this->assertSame([], $props['sales_by_genre']);
        $this->assertSame([], $props['top_sellers']);
        $this->assertSame([], $props['top_games']);
    }

    public function test_the_fee_share_of_a_refunded_key_is_removed_from_the_service_fees(): void
    {
        $seller = User::factory()->seller()->create();
        $refunded = GamesKeys::factory()->sold()->forSeller($seller)->create();
        $kept = GamesKeys::factory()->sold()->forSeller($seller)->create();
        $order = $this->paidOrder([[$refunded, 10], [$kept, 30]], now()->subDay());
        $order->update(['service_fee' => 2, 'total_price' => 42]);
        KeyReport::factory()->withStatus(KeyReportStatus::REFUNDED)->create([
            'order_id' => $order->id,
            'game_key_id' => $refunded->id,
            'seller_id' => $seller->id,
        ]);

        // Frais 2 € répartis au prorata (10/40 et 30/40) : 0,50 € rendus avec la clé remboursée.
        $this->assertSame(1.5, $this->dashboard('?period=30')['summary']['service_fees']);
    }
}
