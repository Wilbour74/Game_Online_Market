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

    public function test_summary_follows_the_definitions_of_the_contract_and_the_refunded_fee_share_is_removed(): void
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

        // Les frais d'une clé remboursée sont rendus au prorata (10/40 de 2 € = 0,50 €).
        $refunded = GamesKeys::factory()->sold()->forSeller($seller)->create();
        $kept = GamesKeys::factory()->sold()->forSeller($seller)->create();
        $order = $this->paidOrder([[$refunded, 10], [$kept, 30]], now()->subDay());
        $order->update(['service_fee' => 2, 'total_price' => 42]);
        KeyReport::factory()->withStatus(KeyReportStatus::REFUNDED)->create([
            'order_id' => $order->id,
            'game_key_id' => $refunded->id,
            'seller_id' => $seller->id,
        ]);

        $this->assertEquals(3.03, $this->dashboard()['summary']['service_fees']);
    }

    public function test_breakdowns_by_genre_and_top_sellers_the_series_and_the_empty_state(): void
    {
        $action = $this->gameWithGenres(['Action']);
        $mixed = $this->gameWithGenres(['Action', 'RPG']);
        $rpg = $this->gameWithGenres(['RPG']);
        $none = $this->gameWithGenres([]);
        $first = User::factory()->seller()->create(['name' => 'Premier']);
        $second = User::factory()->seller()->create(['name' => 'Second']);

        $this->assertFalse($this->dashboard()['has_sales']);

        $this->paidOrder([
            [$this->sold($action, $first), 10],
            [$this->sold($mixed, $first), 20.10],
            [$this->sold($rpg, $second), 5],
            [$this->sold($none), 3.33],
        ]);
        $stockKey = $this->sold($action);
        $this->paidOrder([[$stockKey, 20]], now()->subDays(2));

        $response = $this->actingAs($this->admin)->get('/admin?period=7')->assertOk();
        $props = $this->props($response);

        $this->assertSame('Admin/Dashboard', $this->pageName($response));
        $this->assertNoKeyCodeIn($response, $stockKey);
        // Chaque vente compte pour son genre le plus bas ; la somme égale le volume.
        $this->assertEquals([
            ['name' => 'Action', 'revenue' => 50.10],
            ['name' => 'RPG', 'revenue' => 5.0],
            ['name' => 'Autres', 'revenue' => 3.33],
        ], $props['sales_by_genre']);
        $this->assertEquals($props['summary']['sales_volume'], round(collect($props['sales_by_genre'])->sum('revenue'), 2));
        // Le stock ggdeals n'apparaît pas dans le classement des vendeurs.
        $this->assertEquals([
            ['seller_id' => $first->id, 'name' => 'Premier', 'units_sold' => 2, 'revenue' => 30.1],
            ['seller_id' => $second->id, 'name' => 'Second', 'units_sold' => 1, 'revenue' => 5.0],
        ], $props['top_sellers']);
        $this->assertCount(7, $props['sales_series']);
        $this->assertEquals(58.43, collect($props['sales_series'])->sum('revenue'));

        $this->actingAs($this->admin)->get('/admin?period=365')
            ->assertRedirect('/admin')
            ->assertSessionHas('error');
    }
}
