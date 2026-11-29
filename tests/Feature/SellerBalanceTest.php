<?php

namespace Tests\Feature;

use App\Enums\KeyReportStatus;
use App\Models\GamesKeys;
use App\Models\KeyReport;
use App\Models\User;
use App\Services\SellerBalance;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Support\BuildsSales;
use Tests\TestCase;

class SellerBalanceTest extends TestCase
{
    use BuildsSales, RefreshDatabase;

    private const NOW = '2026-11-20 12:00:00';

    private User $seller;

    protected function setUp(): void
    {
        parent::setUp();

        config(['ggdeals.guarantee_days' => 14]);
        $this->setClock(self::NOW);

        $this->seller = User::factory()->seller()->create();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    private function setClock(string $date): void
    {
        Carbon::setTestNow($date);
        CarbonImmutable::setTestNow($date);
    }

    /**
     * Vente d'une clé du vendeur, payée il y a $daysAgo jours.
     */
    private function sale(float $price, float $daysAgo, ?User $seller = null): GamesKeys
    {
        $key = GamesKeys::factory()->sold()->forSeller($seller ?? $this->seller)->create();

        $this->paidOrder([[$key, $price]], now()->subDays($daysAgo));

        return $key;
    }

    private function report(GamesKeys $key, KeyReportStatus $status): KeyReport
    {
        return KeyReport::factory()->withStatus($status)->create([
            'order_id' => $key->orders()->first()->id,
            'game_key_id' => $key->id,
            'seller_id' => $key->user_id,
        ]);
    }

    /**
     * @return array{available: float, blocked: float, next_unlock_at: ?string, guarantee_days: int}
     */
    private function balance(?User $seller = null): array
    {
        return app(SellerBalance::class)->forSeller($seller ?? $this->seller);
    }

    public function test_unpaid_orders_and_other_sellers_are_ignored(): void
    {
        $other = User::factory()->seller()->create();
        $this->sale(100, daysAgo: 30, seller: $other);
        $this->sale(100, daysAgo: 1, seller: $other);

        $key = GamesKeys::factory()->sold()->forSeller($this->seller)->create();
        $this->pendingOrder([[$key, 45]]);

        $this->assertSame(
            ['available' => 0.0, 'blocked' => 0.0, 'next_unlock_at' => null, 'guarantee_days' => 14],
            $this->balance(),
        );
    }

    public function test_a_sale_is_blocked_until_the_end_of_the_guarantee_delay(): void
    {
        $this->sale(40, daysAgo: 10);
        $this->sale(20, daysAgo: 9);
        $this->sale(30, daysAgo: 30);

        $balance = $this->balance();
        $this->assertSame(30.0, $balance['available']);
        $this->assertSame(60.0, $balance['blocked']);
        // La date de déblocage est celle de la plus ancienne vente bloquée.
        $this->assertEquals(CarbonImmutable::parse('2026-11-24 12:00:00'), CarbonImmutable::parse($balance['next_unlock_at']));

        $this->setClock('2026-11-24 11:59:59');
        $this->assertSame(60.0, $this->balance()['blocked']);

        $this->setClock('2026-11-24 12:00:00');
        $this->assertSame(40.0, $this->balance()['available'] - 30.0);

        // Le délai vient de la configuration.
        config(['ggdeals.guarantee_days' => 7]);
        $balance = $this->balance();
        $this->assertSame(90.0, $balance['available']);
        $this->assertSame(7, $balance['guarantee_days']);
    }

    public function test_an_open_report_blocks_an_old_sale_until_it_is_resolved(): void
    {
        $open = $this->report($this->sale(50, daysAgo: 30), KeyReportStatus::OPEN);
        $this->report($this->sale(15, daysAgo: 20), KeyReportStatus::SELLER_REPLIED);
        $this->sale(5, daysAgo: 20);
        $this->report($this->sale(10, daysAgo: 30), KeyReportStatus::REPLACED)->update(['resolved_at' => now()->subDays(4)]);
        // Remplacée il y a 1 h : l'acheteur peut encore la signaler 72 h, donc bloquée.
        $this->report($this->sale(7, daysAgo: 30), KeyReportStatus::REPLACED)->update(['resolved_at' => now()->subHour()]);

        $balance = $this->balance();
        $this->assertSame(15.0, $balance['available']);
        $this->assertSame(72.0, $balance['blocked']);
        // Un litige n'a pas de date de déblocage.
        $this->assertNull($balance['next_unlock_at']);

        $open->update(['status' => KeyReportStatus::REJECTED, 'resolved_at' => now()]);

        $balance = $this->balance();
        $this->assertSame(65.0, $balance['available']);
        $this->assertSame(22.0, $balance['blocked']);
    }

    public function test_a_refunded_key_leaves_both_balances_and_a_reported_again_key_is_not_counted_twice(): void
    {
        $this->report($this->sale(70, daysAgo: 30), KeyReportStatus::REFUNDED);
        $this->report($this->sale(80, daysAgo: 3), KeyReportStatus::REFUNDED);
        $this->sale(9, daysAgo: 30);
        $this->sale(4, daysAgo: 1);

        $balance = $this->balance();
        $this->assertSame(9.0, $balance['available']);
        $this->assertSame(4.0, $balance['blocked']);

        // Remplacée puis remboursée : exclue.
        $refunded = $this->sale(70, daysAgo: 30);
        $this->report($refunded, KeyReportStatus::REPLACED);
        $refunded->code = 'REPL-ACE-0001';
        $refunded->save();
        $this->report($refunded, KeyReportStatus::REFUNDED);

        // Remplacée, puis re-signalée et encore ouverte : bloquée, comptée une seule fois.
        $reopened = $this->sale(40, daysAgo: 30);
        $this->report($reopened, KeyReportStatus::REPLACED);
        $reopened->code = 'REPL-ACE-0002';
        $reopened->save();
        $this->report($reopened, KeyReportStatus::OPEN);

        // Remplacée une seule fois, il y a plus de 72 h : disponible, comptée une seule fois.
        $this->report($this->sale(11, daysAgo: 30), KeyReportStatus::REPLACED)->update(['resolved_at' => now()->subDays(4)]);

        $balance = $this->balance();
        $this->assertSame(20.0, $balance['available']);
        $this->assertSame(44.0, $balance['blocked']);
    }

    public function test_service_fees_are_not_counted_and_an_order_is_split_per_key(): void
    {
        $key = GamesKeys::factory()->sold()->forSeller($this->seller)->create();
        $this->paidOrder([[$key, 30]], now()->subDays(20))->update(['service_fee' => 2.5, 'total_price' => 32.5]);

        $reported = GamesKeys::factory()->sold()->forSeller($this->seller)->create();
        $fine = GamesKeys::factory()->sold()->forSeller($this->seller)->create();
        $this->paidOrder([[$reported, 11], [$fine, 22]], now()->subDays(20));
        $this->report($reported, KeyReportStatus::OPEN);

        $balance = $this->balance();

        $this->assertSame(52.0, $balance['available']);
        $this->assertSame(11.0, $balance['blocked']);
    }

    public function test_the_seller_space_shows_both_balances_and_a_buyer_cannot_see_them(): void
    {
        $this->sale(40, daysAgo: 10);
        $this->sale(25, daysAgo: 30);

        $props = $this->props($this->actingAs($this->seller)->get('/seller/stats')->assertOk());

        $this->assertSame(25.0, $props['balance']['available']);
        $this->assertSame(40.0, $props['balance']['blocked']);
        $this->assertEquals(CarbonImmutable::parse('2026-11-24 12:00:00'), CarbonImmutable::parse($props['balance']['next_unlock_at']));

        $this->actingAs(User::factory()->create())->get('/seller/stats')->assertForbidden();
    }
}
