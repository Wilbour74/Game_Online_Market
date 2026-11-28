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
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use Mockery\MockInterface;
use Tests\TestCase;

class CartCheckoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cart_is_saved_on_the_server_without_exposing_key_codes_or_client_prices(): void
    {
        $key = GamesKeys::factory()->create(['price' => 12.50, 'promotion' => 20]);

        $this->postJson(route('cart.items.store'), [
            'offer_id' => $key->id,
            'price' => 0.01,
            'seller' => 'Fake seller',
        ])->assertOk()
            ->assertJsonPath('count', 1)
            ->assertJsonPath('total', 10)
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
                ->where('cart.total', 15)
                ->where('waiver.text', WithdrawalWaiver::TEXT)
                ->where('waiver.version', WithdrawalWaiver::VERSION)
                ->where('waiver.warranty_url', null));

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
                    'amount_total' => 1500,
                    'currency' => 'eur',
                ],
            ]);
        });

        $this->post(route('cart.payment.start'), ['accepted' => true])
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
        $this->assertSame('15.00', $order->fresh()->total_price);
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

        foreach ([[], ['accepted' => false], ['accepted' => '0'], ['accepted' => 'no']] as $payload) {
            $this->actingAs($buyer)
                ->from(route('cart.checkout'))
                ->post(route('cart.payment.start'), $payload)
                ->assertRedirect(route('cart.checkout'))
                ->assertSessionHasErrors([
                    'accepted' => 'Vous devez accepter la livraison immédiate et la renonciation au droit de rétractation pour payer.',
                ]);
        }

        $this->assertSame(GameKeyStatus::AVAILABLE, $key->fresh()->status);
        $this->assertDatabaseCount('payment_checkouts', 0);
        $this->assertDatabaseCount('orders', 0);
    }

    public function test_the_waiver_error_is_returned_as_json_for_api_style_calls(): void
    {
        $buyer = User::factory()->create();

        $this->actingAs($buyer)
            ->postJson(route('cart.payment.start'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('accepted');
    }

    public function test_the_checkout_page_exposes_the_exact_waiver_text_and_hides_the_warranty_link(): void
    {
        $key = GamesKeys::factory()->create();
        $buyer = User::factory()->create();
        $this->actingAs($buyer)->postJson(route('cart.items.store'), ['offer_id' => $key->id])->assertOk();

        $this->get(route('cart.checkout'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('Cart/Checkout')
                ->where('waiver.text', 'Je demande la livraison immédiate de mes clés et je renonce à mon droit de rétractation de 14 jours. La garantie ggdeals reste valable.')
                ->where('waiver.warranty_url', null));

        Route::get('/garantie', fn () => 'ok')->name('warranty');
        app('router')->getRoutes()->refreshNameLookups();

        $this->get(route('cart.checkout'))
            ->assertInertia(fn (Assert $page) => $page->where('waiver.warranty_url', route('warranty')));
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

    public function test_guest_cart_can_be_discarded_without_changing_the_account_cart(): void
    {
        $guestKey = GamesKeys::factory()->create();
        $accountKey = GamesKeys::factory()->create();
        $buyer = User::factory()->create();

        $this->postJson(route('cart.items.store'), ['offer_id' => $guestKey->id])->assertOk();
        $this->actingAs($buyer)
            ->postJson(route('cart.items.store'), ['offer_id' => $accountKey->id])
            ->assertOk();

        $this->get(route('cart.checkout'))->assertInertia(fn (Assert $page) => $page->component('Cart/Resolve'));
        $this->post(route('cart.resolve'), ['choice' => 'discard_guest'])
            ->assertRedirect(route('cart.checkout'));
        $this->get(route('cart.checkout'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('Cart/Checkout')
                ->where('cart.count', 1)
                ->where('cart.items.0.offerId', $accountKey->id));
        $this->assertDatabaseMissing('cart_items', ['game_key_id' => $guestKey->id]);
    }

    public function test_registration_with_guest_cart_redirects_to_the_cart_choice(): void
    {
        $key = GamesKeys::factory()->create();
        $this->postJson(route('cart.items.store'), ['offer_id' => $key->id])->assertOk();

        $this->post(route('register'), [
            'firstname' => 'Camille',
            'lastname' => 'Martin',
            'email' => 'camille@example.test',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
        ])->assertRedirect(route('cart.checkout'));

        $this->get(route('cart.checkout'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('Cart/Resolve')
                ->where('guestCount', 1));
    }

    public function test_unconfigured_stripe_does_not_reserve_keys_or_create_a_checkout(): void
    {
        Config::set('services.stripe.secret', '');
        Config::set('services.stripe.webhook_secret', '');
        $key = GamesKeys::factory()->create();
        $buyer = User::factory()->create();

        $this->postJson(route('cart.items.store'), ['offer_id' => $key->id])->assertOk();

        $this->actingAs($buyer)
            ->post(route('cart.payment.start'), ['accepted' => true])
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
            ->post(route('cart.payment.start'), ['accepted' => true])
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
}
