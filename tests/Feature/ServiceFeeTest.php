<?php

namespace Tests\Feature;

use App\Enums\GameKeyStatus;
use App\Models\Games;
use App\Models\GamesKeys;
use App\Models\Order;
use App\Models\PaymentCheckout;
use App\Models\User;
use App\Services\CartService;
use App\Services\PaymentCheckoutService;
use App\Services\ServiceFee;
use App\Services\StripePaymentService;
use App\Support\WithdrawalWaiver;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Mockery\MockInterface;
use Tests\Support\BuildsSales;
use Tests\TestCase;

class ServiceFeeTest extends TestCase
{
    use BuildsSales, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-11-04 12:00:00');
        CarbonImmutable::setTestNow('2026-11-04 12:00:00');
        $this->setFee(5, 0);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    private function setFee(float $percent, float $minimum): void
    {
        config([
            'services.service_fee.percent' => $percent,
            'services.service_fee.min' => $minimum,
        ]);
    }

    /**
     * Un panier de deux clés : 20 € à -25 % sur un jeu à 30 €, puis 12,34 €.
     */
    private function buyerWithCart(): User
    {
        $buyer = User::factory()->create();
        $discounted = GamesKeys::factory()->create([
            'price' => 20,
            'promotion' => 25,
            'game_id' => Games::factory()->create(['initial_price' => 30])->id,
        ]);
        $other = GamesKeys::factory()->create(['price' => 12.34, 'promotion' => 0]);

        foreach ([$discounted, $other] as $key) {
            $this->actingAs($buyer)->postJson(route('cart.items.store'), ['offer_id' => $key->id])->assertOk();
        }

        return $buyer;
    }

    /**
     * Le même panier, réservé comme au clic sur « Payer » (les clés quittent alors le panier affiché).
     *
     * @return array{0: User, 1: PaymentCheckout}
     */
    private function reservedCart(): array
    {
        $buyer = $this->buyerWithCart();

        return [$buyer, $this->reserveFor($buyer)];
    }

    private function reserveFor(User $buyer): PaymentCheckout
    {
        $request = request();
        $request->setUserResolver(fn (): User => $buyer);

        return app(PaymentCheckoutService::class)->reserveCart(
            app(CartService::class)->current($request),
            $buyer,
            WithdrawalWaiver::VERSION,
        );
    }

    public function test_the_fee_is_a_percentage_of_the_paid_price_rounded_to_the_cent(): void
    {
        $this->assertSame(0.5, ServiceFee::for(10.0));
        $this->assertSame(1.25, ServiceFee::for(24.99));
        $this->assertSame(0.01, ServiceFee::for(0.10));
        $this->assertSame(0.0, ServiceFee::for(0.0));
        $this->assertSame(26.24, ServiceFee::priceWithFee(24.99));

        $this->setFee(3, 0);
        $this->assertSame(0.75, ServiceFee::for(24.99));
        $this->assertSame(25.74, ServiceFee::priceWithFee(24.99));
    }

    public function test_the_minimum_applies_per_key_only_when_it_is_higher(): void
    {
        $this->setFee(5, 0.30);

        $this->assertSame(0.3, ServiceFee::for(2.0));
        $this->assertSame(0.3, ServiceFee::for(6.0));
        $this->assertSame(0.5, ServiceFee::for(10.0));
        $this->assertSame(60, ServiceFee::totalCents([2.0, 6.0]));
    }

    public function test_a_zero_setting_adds_no_fee_at_all(): void
    {
        $this->setFee(0, 0);

        $this->assertFalse(ServiceFee::enabled());
        $this->assertSame(0.0, ServiceFee::for(24.99));
        $this->assertSame(24.99, ServiceFee::priceWithFee(24.99));
        $this->assertSame(0, ServiceFee::totalCents([24.99, 10.0]));
    }

    public function test_the_fee_of_several_keys_is_rounded_key_by_key(): void
    {
        $this->assertSame(2, ServiceFee::totalCents([0.10, 0.10]));
        $this->assertSame(250, ServiceFee::totalCents([24.99, 24.99]));
    }

    public function test_the_game_page_shows_each_offer_with_its_fee_and_final_price(): void
    {
        $game = Games::factory()->create();
        GamesKeys::factory()->create(['game_id' => $game->id, 'price' => 24.99, 'promotion' => 0]);
        GamesKeys::factory()->create(['game_id' => $game->id, 'price' => 40, 'promotion' => 50]);

        $this->get(route('games.show', $game))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Games/Show')
                ->where('offers.0.paid_price', 20)
                ->where('offers.0.service_fee', 1)
                ->where('offers.0.final_price', 21)
                ->where('offers.1.paid_price', 24.99)
                ->where('offers.1.service_fee', 1.25)
                ->where('offers.1.final_price', 26.24));
    }

    public function test_the_catalog_tells_the_cards_whether_a_fee_applies(): void
    {
        GamesKeys::factory()->create();

        $this->get(route('games.index'))
            ->assertInertia(fn (Assert $page) => $page->where('service_fee_enabled', true));

        $this->setFee(0, 0);

        $this->get(route('games.index'))
            ->assertInertia(fn (Assert $page) => $page->where('service_fee_enabled', false));
    }

    public function test_the_cart_total_is_the_amount_sent_to_stripe(): void
    {
        $buyer = $this->buyerWithCart();
        $state = $this->actingAs($buyer)->getJson(route('cart.state'))->assertOk()->json();
        $checkout = $this->reserveFor($buyer);

        // 15,00 + 12,34 = 27,34 de clés ; 0,75 + 0,62 = 1,37 de frais, clé par clé.
        $this->assertSame(27.34, $state['subtotal']);
        $this->assertSame(1.37, $state['service_fee']);
        $this->assertSame(28.71, $state['total']);
        $this->assertEquals(15, $state['savings']);

        $lines = app(StripePaymentService::class)->lineItems($checkout);
        $sent = array_sum(array_map(fn (array $line): int => $line['price_data']['unit_amount'] * $line['quantity'], $lines));

        $this->assertSame((int) round($state['total'] * 100), $sent);
        $this->assertSame((int) round((float) $checkout->total_price * 100), $sent);
        $this->assertCount(3, $lines);
        $this->assertSame('Frais de service', end($lines)['price_data']['product_data']['name']);
        $this->assertSame(137, end($lines)['price_data']['unit_amount']);
        $this->assertSame('1.37', $checkout->service_fee);
    }

    public function test_stripe_gets_no_fee_line_when_the_fee_is_zero(): void
    {
        $this->setFee(0, 0);
        [, $checkout] = $this->reservedCart();

        $lines = app(StripePaymentService::class)->lineItems($checkout);

        $this->assertCount(2, $lines);
        $this->assertSame('0.00', $checkout->service_fee);
        $this->assertSame('27.34', $checkout->total_price);
    }

    public function test_the_confirmation_page_shows_the_same_total_as_the_checkout(): void
    {
        $buyer = $this->buyerWithCart();

        $this->actingAs($buyer)->get(route('cart.checkout'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Cart/Checkout')
                ->where('cart.subtotal', 27.34)
                ->where('cart.savings', 15)
                ->where('cart.service_fee', 1.37)
                ->where('cart.total', 28.71));

        $this->assertSame('28.71', $this->reserveFor($buyer)->total_price);
    }

    public function test_a_paid_checkout_becomes_an_order_with_its_fee_and_the_key_prices_untouched(): void
    {
        [$buyer, $checkout] = $this->reservedCart();

        $order = app(PaymentCheckoutService::class)->complete($checkout, 'pi_fee', 2871, 'eur');

        $this->assertNotNull($order);
        $this->assertSame('1.37', $order->fresh()->service_fee);
        $this->assertSame('28.71', $order->fresh()->total_price);
        $unitPrices = $order->gameKeys()->get()
            ->map(fn (GamesKeys $key): float => (float) $key->pivot->unit_price)
            ->sort()
            ->values()
            ->all();
        $this->assertSame([12.34, 15.0], $unitPrices);
        $this->assertEqualsWithDelta(
            (float) $order->total_price,
            array_sum($unitPrices) + (float) $order->service_fee,
            0.001,
        );
        $this->assertSame($buyer->id, $order->user_id);
    }

    public function test_an_amount_that_ignores_the_fee_or_differs_is_refused(): void
    {
        [, $checkout] = $this->reservedCart();
        $service = app(PaymentCheckoutService::class);

        $this->assertNull($service->complete($checkout, 'pi_nofee', 2734, 'eur'));
        $this->assertNull($service->complete($checkout, 'pi_more', 2872, 'eur'));
        $this->assertNull($service->complete($checkout, 'pi_null', null, 'eur'));

        $this->assertDatabaseCount('orders', 0);
        $this->assertSame('pending', $checkout->fresh()->status);
        $this->assertSame(2, GamesKeys::query()->where('status', GameKeyStatus::RESERVED)->count());
    }

    public function test_the_webhook_rejects_a_paid_amount_that_does_not_match_the_checkout(): void
    {
        [, $checkout] = $this->reservedCart();
        $checkout->update(['stripe_session_id' => 'cs_test_fee']);

        $this->mock(StripePaymentService::class, function (MockInterface $mock) use ($checkout): void {
            $mock->shouldReceive('verifyWebhook')->once()->andReturn([
                'type' => 'checkout.session.completed',
                'session' => [
                    'id' => 'cs_test_fee',
                    'payment_status' => 'paid',
                    'payment_intent' => 'pi_test_fee',
                    'checkout_id' => (string) $checkout->id,
                    // Le prix des clés seul : les frais manquent.
                    'amount_total' => 2734,
                    'currency' => 'eur',
                ],
            ]);
        });

        $this->post(route('stripe.webhook'), [], ['Stripe-Signature' => 'sig'])->assertStatus(409);

        $this->assertDatabaseCount('orders', 0);
        $this->assertSame('pending', $checkout->fresh()->status);
    }

    public function test_the_webhook_accepts_the_amount_with_the_fee(): void
    {
        [, $checkout] = $this->reservedCart();
        $checkout->update(['stripe_session_id' => 'cs_test_ok']);

        $this->mock(StripePaymentService::class, function (MockInterface $mock) use ($checkout): void {
            $mock->shouldReceive('verifyWebhook')->once()->andReturn([
                'type' => 'checkout.session.completed',
                'session' => [
                    'id' => 'cs_test_ok',
                    'payment_status' => 'paid',
                    'payment_intent' => 'pi_test_ok',
                    'checkout_id' => (string) $checkout->id,
                    'amount_total' => 2871,
                    'currency' => 'eur',
                ],
            ]);
        });

        $this->post(route('stripe.webhook'), [], ['Stripe-Signature' => 'sig'])->assertOk();

        $this->assertSame(1, Order::query()->count());
        $this->assertSame('1.37', Order::query()->firstOrFail()->service_fee);
    }

    public function test_a_non_zero_minimum_goes_from_the_cart_to_stripe_and_the_webhook(): void
    {
        $this->setFee(5, 0.30);
        $buyer = User::factory()->create();

        // 2,00 : 5 % = 0,10, le minimum de 0,30 s'applique. 10,00 : 5 % = 0,50 l'emporte.
        foreach ([2.0, 10.0] as $price) {
            $key = GamesKeys::factory()->create(['price' => $price, 'promotion' => 0]);
            $this->actingAs($buyer)->postJson(route('cart.items.store'), ['offer_id' => $key->id])->assertOk();
        }

        $state = $this->actingAs($buyer)->getJson(route('cart.state'))->assertOk()->json();
        $this->assertEquals(12.0, $state['subtotal']);
        $this->assertSame(0.8, $state['service_fee']);
        $this->assertSame(12.8, $state['total']);

        $checkout = $this->reserveFor($buyer);
        $checkout->update(['stripe_session_id' => 'cs_test_min']);
        $this->assertSame('0.80', $checkout->service_fee);
        $this->assertSame('12.80', $checkout->total_price);

        $lines = app(StripePaymentService::class)->lineItems($checkout);
        $sent = array_sum(array_map(fn (array $line): int => $line['price_data']['unit_amount'] * $line['quantity'], $lines));
        $this->assertSame(1280, $sent);
        $this->assertSame(80, end($lines)['price_data']['unit_amount']);

        $this->mock(StripePaymentService::class, function (MockInterface $mock) use ($checkout): void {
            $mock->shouldReceive('verifyWebhook')->once()->andReturn([
                'type' => 'checkout.session.completed',
                'session' => [
                    'id' => 'cs_test_min',
                    'payment_status' => 'paid',
                    'payment_intent' => 'pi_test_min',
                    'checkout_id' => (string) $checkout->id,
                    'amount_total' => 1280,
                    'currency' => 'eur',
                ],
            ]);
        });

        $this->post(route('stripe.webhook'), [], ['Stripe-Signature' => 'sig'])->assertOk();

        $order = Order::query()->firstOrFail();
        $this->assertSame('0.80', $order->service_fee);
        $this->assertSame('12.80', $order->total_price);
    }

    public function test_a_replayed_webhook_keeps_a_single_order_with_the_right_fee(): void
    {
        [, $checkout] = $this->reservedCart();
        $checkout->update(['stripe_session_id' => 'cs_test_replay']);

        $this->mock(StripePaymentService::class, function (MockInterface $mock) use ($checkout): void {
            $mock->shouldReceive('verifyWebhook')->twice()->andReturn([
                'type' => 'checkout.session.completed',
                'session' => [
                    'id' => 'cs_test_replay',
                    'payment_status' => 'paid',
                    'payment_intent' => 'pi_test_replay',
                    'checkout_id' => (string) $checkout->id,
                    'amount_total' => 2871,
                    'currency' => 'eur',
                ],
            ]);
        });

        $this->post(route('stripe.webhook'), [], ['Stripe-Signature' => 'sig'])->assertOk();
        $this->post(route('stripe.webhook'), [], ['Stripe-Signature' => 'sig'])->assertOk();

        $this->assertSame(1, Order::query()->count());
        $order = Order::query()->firstOrFail();
        $this->assertSame('1.37', $order->service_fee);
        $this->assertSame('28.71', $order->total_price);
        $this->assertSame(2, $order->gameKeys()->count());
    }

    public function test_seller_revenue_and_admin_volume_exclude_the_fee_and_the_admin_sees_the_fees_apart(): void
    {
        $seller = User::factory()->seller()->create();
        $admin = User::factory()->admin()->create();
        $key = fn (): GamesKeys => GamesKeys::factory()->sold()->forSeller($seller)->create();

        $this->paidOrder([[$key(), 20], [$key(), 10]], now()->subDay())
            ->update(['service_fee' => 1.5, 'total_price' => 31.5]);
        $this->paidOrder([[$key(), 40]], now())
            ->update(['service_fee' => 2, 'total_price' => 42]);
        $this->paidOrder([[$key(), 100]], now()->subDays(60))
            ->update(['service_fee' => 5, 'total_price' => 105]);
        $this->pendingOrder([[GamesKeys::factory()->reserved()->forSeller($seller)->create(), 50]])
            ->update(['service_fee' => 2.5, 'total_price' => 52.5]);

        $stats = $this->props($this->actingAs($seller)->get('/seller/stats?period=30')->assertOk());
        $this->assertSame(70.0, $stats['summary']['revenue']);
        $this->assertEqualsWithDelta(70.0, array_sum(array_column($stats['revenue_series'], 'revenue')), 0.001);

        $dashboard = $this->props($this->actingAs($admin)->get('/admin?period=30')->assertOk());
        $this->assertSame(70.0, $dashboard['summary']['sales_volume']);
        $this->assertSame(3.5, $dashboard['summary']['service_fees']);
        $this->assertEqualsWithDelta(70.0, array_sum(array_column($dashboard['sales_by_genre'], 'revenue')), 0.001);

        $wide = $this->props($this->actingAs($admin)->get('/admin?period=90')->assertOk());
        $this->assertSame(170.0, $wide['summary']['sales_volume']);
        $this->assertSame(8.5, $wide['summary']['service_fees']);
    }

    public function test_the_buyer_order_page_shows_the_fee_included_in_the_total(): void
    {
        $buyer = User::factory()->create();
        $order = $this->paidOrder([[GamesKeys::factory()->sold()->create(), 20]], buyer: $buyer);
        $order->update(['service_fee' => 1, 'total_price' => 21]);

        $this->actingAs($buyer)->get(route('profile.orders.show', $order))
            ->assertInertia(fn (Assert $page) => $page
                ->where('order.service_fee', 1)
                ->where('order.total_price', 21));
    }
}
