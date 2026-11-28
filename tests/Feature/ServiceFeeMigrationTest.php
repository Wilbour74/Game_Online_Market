<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Rejoue la migration des frais sur des commandes créées avant elle.
 * Pas de RefreshDatabase : le test pilote lui-même les migrations.
 */
class ServiceFeeMigrationTest extends TestCase
{
    private const MIGRATION = '2026_11_28_000040_add_service_fee_to_orders_and_payment_checkouts';

    protected function setUp(): void
    {
        parent::setUp();

        Artisan::call('migrate:fresh');
        Artisan::call('migrate:rollback', ['--step' => $this->stepsBackToFees()]);
    }

    protected function tearDown(): void
    {
        // Sur une vraie base, les tests suivants attendent le schéma complet.
        Artisan::call('migrate:fresh');

        parent::tearDown();
    }

    private function stepsBackToFees(): int
    {
        return DB::table('migrations')->where('migration', '>=', self::MIGRATION)->count();
    }

    public function test_existing_orders_get_no_fee_and_the_rollback_drops_the_columns(): void
    {
        $this->assertFalse(Schema::hasColumn('orders', 'service_fee'));
        $userId = DB::table('users')->insertGetId(User::factory()->raw());
        $orderId = DB::table('orders')->insertGetId(['user_id' => $userId, 'total_price' => '42.50', 'status' => 'paid']);

        Artisan::call('migrate');

        $this->assertTrue(Schema::hasColumn('orders', 'service_fee'));
        $this->assertTrue(Schema::hasColumn('payment_checkouts', 'service_fee'));
        $order = Order::query()->findOrFail($orderId);
        $this->assertSame('0.00', $order->service_fee);
        $this->assertSame('42.50', $order->total_price);

        Artisan::call('migrate:rollback', ['--step' => $this->stepsBackToFees()]);

        $this->assertFalse(Schema::hasColumn('orders', 'service_fee'));
        $this->assertFalse(Schema::hasColumn('payment_checkouts', 'service_fee'));
        $this->assertSame(1, DB::table('orders')->where('id', $orderId)->count());
    }
}
