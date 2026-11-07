<?php

namespace Tests\Feature;

use App\Enums\GameKeyStatus;
use App\Enums\SellerStatus;
use App\Enums\StatusEnum;
use App\Enums\UserRole;
use App\Models\Games;
use App\Models\GamesKeys;
use App\Models\Order;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Tests\Support\BuildsSales;
use Tests\TestCase;

class DemoDataSeederTest extends TestCase
{
    use BuildsSales, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
    }

    public function test_demo_accounts_exist_with_the_expected_roles(): void
    {
        $expected = [
            'acheteur@ggdeals.test' => UserRole::USER,
            'vendeur@ggdeals.test' => UserRole::SELLER,
            'admin@ggdeals.test' => UserRole::ADMIN,
        ];

        foreach ($expected as $email => $role) {
            $user = User::query()->where('email', $email)->sole();

            $this->assertSame($role, $user->role);
            $this->assertTrue(Hash::check('password', $user->password));
        }

        $this->assertSame(1, User::query()->where('seller_status', SellerStatus::PENDING)->count());
    }

    public function test_demo_data_covers_every_status_on_ninety_days(): void
    {
        foreach (GameKeyStatus::cases() as $status) {
            $this->assertTrue(GamesKeys::query()->where('status', $status)->exists(), $status->value);
        }

        $this->assertTrue(Order::query()->where('status', StatusEnum::PAID)->exists());
        $this->assertTrue(Order::query()->where('status', StatusEnum::AWAITING_PAYMENT)->exists());
        $this->assertFalse(Order::query()->where('created_at', '<', now()->subDays(91))->exists());
        $this->assertFalse(Order::query()->where('status', StatusEnum::PAID)->whereNull('paid_at')->exists());
        $this->assertTrue(Games::query()->whereHas('types')->exists());
        $this->assertFalse(Order::query()->whereDoesntHave('gameKeys')->exists());
    }

    public function test_order_totals_equal_the_sum_of_their_lines(): void
    {
        foreach (Order::query()->get() as $order) {
            $this->assertEqualsWithDelta(
                (float) $order->total_price,
                (float) DB::table('products_orders')->where('order_id', $order->id)->sum('unit_price'),
                0.001,
            );
        }
    }

    public function test_seeding_twice_creates_nothing_more(): void
    {
        $orders = Order::query()->count();

        $this->seed(DatabaseSeeder::class);

        $this->assertSame($orders, Order::query()->count());
    }

    public function test_the_demo_seeder_refuses_to_run_outside_local_and_testing(): void
    {
        // Le contrôle d'environnement passe avant celui des comptes déjà présents.
        $this->app['env'] = 'production';

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('réservées aux environnements local et testing');

        // Appel direct : en production, db:seed demanderait d'abord une confirmation.
        $this->app->make(DemoDataSeeder::class)->run();
    }

    public function test_the_admin_dashboard_is_coherent_on_demo_data(): void
    {
        $admin = User::query()->where('email', 'admin@ggdeals.test')->sole();

        $props = $this->props($this->actingAs($admin)->get('/admin?period=90')->assertOk());

        $this->assertTrue($props['has_sales']);
        $this->assertEqualsWithDelta(
            $props['summary']['sales_volume'],
            collect($props['sales_by_genre'])->sum('revenue'),
            0.001,
        );
    }
}
