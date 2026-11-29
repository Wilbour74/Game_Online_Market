<?php

namespace Tests\Feature;

use App\Enums\GameKeyStatus;
use App\Enums\StatusEnum;
use App\Models\Cart;
use App\Models\GamesKeys;
use App\Models\Order;
use App\Models\PaymentCheckout;
use App\Models\User;
use App\Services\StripePaymentService;
use App\Support\WithdrawalWaiver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Inertia\Testing\AssertableInertia as Assert;
use Mockery\MockInterface;
use Tests\TestCase;

class CartCheckoutTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{accepted: true, waiver: array{version: string}} */
    private function waiverPayload(): array
    {
        return ['accepted' => true, 'waiver' => ['version' => WithdrawalWaiver::VERSION]];
    }

    public function test_guest_cart_is_saved_on_the_server_without_exposing_key_codes_or_client_prices(): void
    {
        $key = GamesKeys::factory()->create(['price' => 12.50, 'promotion' => 20]);

        $this->postJson(route('cart.items.store'), [
            'offer_id' => $key->id,
            'price' => 0.01,
            'seller' => 'Fake seller',
        ])->assertOk()
            ->assertJsonPath('count', 1)
            ->assertJsonPath('subtotal', 10)
            ->assertJsonPath('service_fee', 0.5)
            ->assertJsonPath('total', 10.5)
            ->assertJsonPath('items.0.price', 10)
            ->assertJsonMissingPath('items.0.code');

        $cart = Cart::query()->whereNotNull('session_token')->firstOrFail();
        $this->assertDatabaseHas('cart_items', [
            'cart_id' => $cart->id,
            'game_key_id' => $key->id,
        ]);
        $this->assertStringNotContainsString($key->code, $this->getJson(route('cart.state'))->getContent());
    }

    public function test_checkout_requires_login_and_does_not_create_an_order_until_stripe_confirms_payment(): void
    {
        $key = GamesKeys::factory()->create(['price' => 20, 'promotion' => 25]);
        $buyer = User::factory()->create();

        $this->postJson(route('cart.items.store'), ['offer_id' => $key->id])->assertOk();
        $this->get(route('cart.checkout'))->assertRedirect(route('login'));

        $this->post(route('login'), [
            'email' => $buyer->email,
            'password' => 'password',
        ])->assertRedirect(route('cart.checkout'));

        $this->get(route('cart.checkout'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Cart/Resolve')
                ->where('guestCount', 1)
                ->where('accountCount', 0));

        $this->post(route('cart.resolve'), ['choice' => 'transfer_guest'])
            ->assertRedirect(route('cart.checkout'));
        $this->get(route('cart.checkout'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Cart/Checkout')
                ->where('cart.count', 1)
                ->where('cart.subtotal', 15)
                ->where('cart.service_fee', 0.75)
                ->where('cart.total', 15.75)
                ->where('waiver.text', WithdrawalWaiver::TEXT)
                ->where('waiver.version', WithdrawalWaiver::VERSION)
                ->where('waiver.warranty_url', route('warranty')));

        $this->assertDatabaseCount('orders', 0);
        $this->assertSame(GameKeyStatus::AVAILABLE, $key->fresh()->status);
        $this->assertFalse(Cart::query()->whereNotNull('session_token')->exists());
        $this->assertDatabaseCount('cart_items', 1);

        $this->mock(StripePaymentService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('isConfigured')->once()->andReturnTrue();
            $mock->shouldReceive('createCheckout')->once()->andReturn([
                'id' => 'cs_test_checkout',
                'url' => 'https://checkout.stripe.test/session',
            ]);
            $mock->shouldReceive('verifyWebhook')->once()->andReturn([
                'type' => 'checkout.session.completed',
                'session' => [
                    'id' => 'cs_test_checkout',
                    'payment_status' => 'paid',
                    'payment_intent' => 'pi_test_payment',
                    'checkout_id' => '1',
                    'amount_total' => 1575,
                    'currency' => 'eur',
                ],
            ]);
        });

        $this->post(route('cart.payment.start'), $this->waiverPayload())
            ->assertRedirect('https://checkout.stripe.test/session');

        $checkout = PaymentCheckout::query()->firstOrFail();
        $this->assertSame('pending', $checkout->status);
        $this->assertNotNull($checkout->withdrawal_waived_at);
        $this->assertSame(WithdrawalWaiver::VERSION, $checkout->withdrawal_waiver_version);
        $this->assertSame(GameKeyStatus::RESERVED, $key->fresh()->status);
        $this->assertDatabaseCount('orders', 0);

        $this->post(route('stripe.webhook'), [], ['Stripe-Signature' => 'test-signature'])
            ->assertOk();

        $order = Order::query()->where('user_id', $buyer->id)->firstOrFail();
        $this->assertSame(StatusEnum::PAID, $order->status);
        $this->assertSame('15.75', $order->fresh()->total_price);
        $this->assertSame('0.75', $order->fresh()->service_fee);
        $this->assertEquals($checkout->withdrawal_waived_at, $order->withdrawal_waived_at);
        $this->assertSame(WithdrawalWaiver::VERSION, $order->withdrawal_waiver_version);
        $this->assertSame(GameKeyStatus::SOLD, $key->fresh()->status);
        $this->assertSame(15.0, (float) $order->gameKeys()->firstOrFail()->pivot->unit_price);
        $this->assertSame('paid', $checkout->fresh()->status);
        $this->assertDatabaseCount('cart_items', 0);
    }

    public function test_payment_is_refused_without_the_withdrawal_waiver(): void
    {
        $key = GamesKeys::factory()->create();
        $buyer = User::factory()->create();
        $this->actingAs($buyer)->postJson(route('cart.items.store'), ['offer_id' => $key->id])->assertOk();

        $this->mock(StripePaymentService::class, function (MockInterface $mock): void {
            $mock->shouldNotReceive('createCheckout');
        });

        foreach ([[], ['accepted' => false], ['accepted' => true], ['accepted' => true, 'waiver' => ['version' => '1999-01-01']]] as $payload) {
            $this->actingAs($buyer)
                ->from(route('cart.checkout'))
                ->post(route('cart.payment.start'), $payload)
                ->assertRedirect(route('cart.checkout'))
                ->assertSessionHasErrors();
        }

        $this->actingAs($buyer)->postJson(route('cart.payment.start'))->assertUnprocessable()->assertJsonValidationErrors('accepted');

        $this->assertSame(GameKeyStatus::AVAILABLE, $key->fresh()->status);
        $this->assertDatabaseCount('payment_checkouts', 0);
        $this->assertDatabaseCount('orders', 0);
    }

    public function test_the_success_page_copies_the_waiver_date_and_version_onto_the_order(): void
    {
        $key = GamesKeys::factory()->create(['price' => 15, 'promotion' => 0]);
        $buyer = User::factory()->create();
        $this->actingAs($buyer)->postJson(route('cart.items.store'), ['offer_id' => $key->id])->assertOk();

        $this->mock(StripePaymentService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('isConfigured')->once()->andReturnTrue();
            $mock->shouldReceive('createCheckout')->once()->andReturn([
                'id' => 'cs_test_success',
                'url' => 'https://checkout.stripe.test/session',
            ]);
            $mock->shouldReceive('retrieveCheckout')->once()->with('cs_test_success')->andReturn([
                'id' => 'cs_test_success',
                'payment_status' => 'paid',
                'payment_intent' => 'pi_test_success',
                'amount_total' => 1575,
                'currency' => 'eur',
            ]);
        });

        $this->post(route('cart.payment.start'), $this->waiverPayload())
            ->assertRedirect('https://checkout.stripe.test/session');
        $checkout = PaymentCheckout::query()->firstOrFail();

        $this->get(route('cart.payment.success', ['session_id' => 'cs_test_success']))
            ->assertSessionHas('success');

        $order = Order::query()->where('user_id', $buyer->id)->firstOrFail();
        $this->assertSame(StatusEnum::PAID, $order->status);
        $this->assertNotNull($order->withdrawal_waived_at);
        $this->assertEquals($checkout->withdrawal_waived_at, $order->withdrawal_waived_at);
        $this->assertSame(WithdrawalWaiver::VERSION, $order->withdrawal_waiver_version);
    }

    public function test_guest_cart_is_transferred_into_the_account_cart_after_user_choice(): void
    {
        $guestKey = GamesKeys::factory()->create();
        $userKey = GamesKeys::factory()->create();
        $buyer = User::factory()->create();

        $this->postJson(route('cart.items.store'), ['offer_id' => $guestKey->id])->assertOk();
        $this->actingAs($buyer)
            ->postJson(route('cart.items.store'), ['offer_id' => $userKey->id])
            ->assertOk();

        $this->get(route('cart.checkout'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Cart/Resolve')
                ->where('guestCount', 1)
                ->where('accountCount', 1));

        $this->post(route('cart.resolve'), ['choice' => 'transfer_guest'])
            ->assertRedirect(route('cart.checkout'));

        $this->get(route('cart.checkout'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Cart/Checkout')
                ->where('cart.count', 2)
                ->has('cart.items', 2));
        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseHas('cart_items', [
            'cart_id' => Cart::query()->where('user_id', $buyer->id)->value('id'),
            'game_key_id' => $guestKey->id,
        ]);
        $this->assertDatabaseHas('cart_items', ['game_key_id' => $userKey->id]);
    }

    public function test_unconfigured_stripe_does_not_reserve_keys_or_create_a_checkout(): void
    {
        Config::set('services.stripe.secret', '');
        Config::set('services.stripe.webhook_secret', '');
        $key = GamesKeys::factory()->create();
        $buyer = User::factory()->create();

        $this->postJson(route('cart.items.store'), ['offer_id' => $key->id])->assertOk();

        $this->actingAs($buyer)
            ->post(route('cart.payment.start'), $this->waiverPayload())
            ->assertRedirect(route('cart.checkout'))
            ->assertSessionHas('error');

        $this->assertSame(GameKeyStatus::AVAILABLE, $key->fresh()->status);
        $this->assertDatabaseCount('payment_checkouts', 0);
        $this->assertDatabaseCount('orders', 0);
    }

    public function test_unavailable_offers_are_rejected_and_not_ordered(): void
    {
        $key = GamesKeys::factory()->create();
        $this->postJson(route('cart.items.store'), ['offer_id' => $key->id])->assertOk();
        $key->update(['status' => GameKeyStatus::RESERVED]);

        $this->mock(StripePaymentService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('isConfigured')->once()->andReturnTrue();
        });
        $this->actingAs(User::factory()->create())
            ->post(route('cart.payment.start'), $this->waiverPayload())
            ->assertRedirect(route('cart.checkout'))
            ->assertSessionHas('error');

        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseHas('cart_items', ['game_key_id' => $key->id]);
    }

    public function test_expired_unpaid_orders_release_reserved_keys(): void
    {
        $key = GamesKeys::factory()->reserved()->create();
        $order = Order::factory()->create([
            'status' => StatusEnum::AWAITING_PAYMENT,
            'expires_at' => now()->subMinute(),
        ]);
        $order->gameKeys()->attach($key->id, ['unit_price' => 10]);

        $this->artisan('orders:expire')->assertSuccessful();

        $this->assertSame(StatusEnum::EXPIRED, $order->fresh()->status);
        $this->assertSame(GameKeyStatus::AVAILABLE, $key->fresh()->status);
    }

    public function test_the_expiry_command_survives_a_stripe_failure_and_flags_unmatched_paid_sessions(): void
    {
        $buyer = User::factory()->create();
        $make = fn (string $session): PaymentCheckout => PaymentCheckout::query()->create([
            'user_id' => $buyer->id,
            'total_price' => 10,
            'status' => 'pending',
            'stripe_session_id' => $session,
            'expires_at' => now()->subMinute(),
        ]);
        $broken = $make('cs_broken');
        $unmatched = $make('cs_unmatched');
        $stale = $make('cs_stale');

        $this->mock(StripePaymentService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('retrieveCheckout')->with('cs_broken')->andThrow(new \RuntimeException('Stripe down'));
            $mock->shouldReceive('retrieveCheckout')->with('cs_unmatched')->andReturn([
                'status' => 'complete', 'payment_status' => 'paid', 'payment_intent' => 'pi_x', 'amount_total' => 1000, 'currency' => 'eur',
            ]);
            $mock->shouldReceive('retrieveCheckout')->with('cs_stale')->andReturn([
                'status' => 'expired', 'payment_status' => 'unpaid', 'payment_intent' => null, 'amount_total' => 1000, 'currency' => 'eur',
            ]);
        });

        $this->artisan('payment-checkouts:expire')->assertFailed();

        $this->assertSame('pending', $broken->fresh()->status);
        $this->assertSame('mismatch', $unmatched->fresh()->status);
        $this->assertSame('expired', $stale->fresh()->status);
    }
}
