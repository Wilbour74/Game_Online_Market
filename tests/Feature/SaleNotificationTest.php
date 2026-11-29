<?php

namespace Tests\Feature;

use App\Enums\Launcher;
use App\Models\Games;
use App\Models\GamesKeys;
use App\Models\PaymentCheckout;
use App\Models\User;
use App\Notifications\SaleNotification;
use App\Services\PaymentCheckoutService;
use App\Services\SaleNotifier;
use App\Services\StripePaymentService;
use App\Services\UserAccountService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Notifications\Events\NotificationSending;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Mockery\MockInterface;
use Tests\Support\BuildsSales;
use Tests\TestCase;

class SaleNotificationTest extends TestCase
{
    use BuildsSales, RefreshDatabase;

    /**
     * Checkout en attente dont chaque clé est réservée, au prix indiqué.
     *
     * @param  list<array{0: GamesKeys, 1: float}>  $lines
     */
    private function checkout(array $lines, ?User $buyer = null, string $session = 'cs_sale'): PaymentCheckout
    {
        $checkout = PaymentCheckout::query()->create([
            'user_id' => ($buyer ?? User::factory()->create())->id,
            'total_price' => array_sum(array_column($lines, 1)),
            'status' => 'pending',
            'expires_at' => now()->addMinutes(32),
            'stripe_session_id' => $session,
        ]);

        foreach ($lines as [$key, $price]) {
            $key->update(['status' => 'reserved']);
            $checkout->items()->create(['game_key_id' => $key->id, 'unit_price' => $price]);
        }

        return $checkout;
    }

    private function complete(PaymentCheckout $checkout): void
    {
        app(PaymentCheckoutService::class)->complete(
            $checkout,
            'pi_sale',
            (int) round((float) $checkout->total_price * 100),
            'eur',
        );
    }

    private function key(User $seller, string $game, Launcher $launcher = Launcher::STEAM): GamesKeys
    {
        return GamesKeys::factory()
            ->forSeller($seller)
            ->onLauncher($launcher)
            ->create(['game_id' => Games::factory()->create(['name' => $game])->id, 'price' => 10]);
    }

    public function test_each_seller_gets_one_notification_that_groups_their_keys(): void
    {
        Notification::fake();
        $first = User::factory()->seller()->create();
        $second = User::factory()->seller()->create();
        $closed = User::factory()->seller()->create();

        $checkout = $this->checkout([
            [$this->key($first, 'Alpha'), 12.50],
            [$this->key($first, 'Beta', Launcher::GOG), 7.00],
            [$this->key($second, 'Gamma', Launcher::EPIC), 20.00],
            [$this->key($closed, 'Delta'), 3.00],
            [GamesKeys::factory()->create(), 5.00],
        ]);
        $closed->forceFill(['anonymized_at' => now()])->save();

        $this->complete($checkout);

        Notification::assertSentToTimes($first, SaleNotification::class, 1);
        Notification::assertSentToTimes($second, SaleNotification::class, 1);
        Notification::assertNotSentTo($closed, SaleNotification::class);
        Notification::assertCount(2);

        Notification::assertSentTo($first, SaleNotification::class, function (SaleNotification $notification) use ($checkout): bool {
            $this->assertSame($checkout->fresh()->order_id, $notification->orderId);
            $this->assertCount(2, $notification->lines);
            $this->assertSame(19.5, $notification->earnings());

            return true;
        });
    }

    public function test_a_sale_is_never_notified_twice(): void
    {
        $seller = User::factory()->seller()->create();
        $checkout = $this->checkout([[$this->key($seller, 'Alpha'), 10.0]]);

        $this->complete($checkout);
        $this->complete($checkout->fresh());
        $this->assertSame(1, $seller->notifications()->count());

        $order = $checkout->fresh()->order;
        app(SaleNotifier::class)->notifyOrder($order);
        $this->assertSame(1, $seller->notifications()->count());

        $this->expectException(QueryException::class);
        $seller->notifyNow(SaleNotification::forSeller($order, $seller));
    }

    public function test_a_webhook_replay_sends_a_notification_lost_after_the_commit(): void
    {
        $seller = User::factory()->seller()->create();
        $checkout = $this->checkout([[$this->key($seller, 'Alpha'), 10.0]]);
        $this->complete($checkout);
        $seller->notifications()->delete();

        $this->mock(StripePaymentService::class, function (MockInterface $mock) use ($checkout): void {
            $mock->shouldReceive('verifyWebhook')->twice()->andReturn([
                'type' => 'checkout.session.completed',
                'session' => [
                    'id' => 'cs_sale',
                    'payment_status' => 'paid',
                    'payment_intent' => 'pi_sale',
                    'checkout_id' => (string) $checkout->id,
                    'amount_total' => 1000,
                    'currency' => 'eur',
                ],
            ]);
        });

        $this->post(route('stripe.webhook'), [], ['Stripe-Signature' => 'x'])->assertOk();
        $this->post(route('stripe.webhook'), [], ['Stripe-Signature' => 'x'])->assertOk();

        $this->assertSame(1, $seller->notifications()->count());
    }

    public function test_a_failing_notification_never_cancels_the_payment_or_the_other_sellers(): void
    {
        $first = User::factory()->seller()->create();
        $second = User::factory()->seller()->create();
        $order = $this->paidOrder([
            [$this->key($first, 'Alpha'), 10.0],
            [$this->key($second, 'Beta'), 10.0],
        ]);
        Event::listen(NotificationSending::class, function (NotificationSending $event) use ($first): void {
            if ($event->notifiable->is($first)) {
                throw new \RuntimeException('boom');
            }
        });

        app(SaleNotifier::class)->notifyOrder($order);

        $this->assertSame(0, $first->notifications()->count());
        $this->assertSame(1, $second->notifications()->count());

        $seller = User::factory()->seller()->create();
        $checkout = $this->checkout([[$this->key($seller, 'Gamma'), 10.0]], session: 'cs_boom');
        $this->mock(SaleNotifier::class, fn (MockInterface $mock) => $mock
            ->shouldReceive('notifyOrder')->once()->andThrow(new \RuntimeException('boom')));

        $this->complete($checkout);

        $this->assertSame('paid', $checkout->fresh()->status);
        $this->assertNotNull($checkout->fresh()->order_id);
    }

    public function test_the_email_is_queued_unless_the_seller_turned_it_off_and_the_database_copy_stays(): void
    {
        Queue::fake();
        $seller = User::factory()->seller()->create();
        $muted = User::factory()->seller()->create(['sale_emails_enabled' => false]);
        $order = $this->paidOrder([
            [$this->key($seller, 'Alpha'), 10.0],
            [$this->key($muted, 'Beta'), 10.0],
        ]);

        app(SaleNotifier::class)->notifyOrder($order);

        Queue::assertPushed(SendQueuedNotifications::class, fn (SendQueuedNotifications $job): bool => $job->channels === ['mail']
            && $job->notifiables->first()->is($seller));
        Queue::assertNotPushed(SendQueuedNotifications::class, fn (SendQueuedNotifications $job): bool => $job->channels === ['mail']
            && $job->notifiables->first()->is($muted));
    }

    public function test_the_notification_holds_no_key_code_and_no_buyer_data(): void
    {
        $seller = User::factory()->seller()->create();
        $buyer = User::factory()->create([
            'name' => 'Camille Acheteuse',
            'firstname' => 'Camille',
            'lastname' => 'Acheteuse',
            'email' => 'camille.acheteuse@example.test',
        ]);
        $key = $this->key($seller, 'Alpha');
        $order = $this->paidOrder([[$key, 10.0]], buyer: $buyer);

        $notification = SaleNotification::forSeller($order, $seller);
        $mail = $notification->toMail($seller);
        $rendered = (string) $mail->render();
        $payload = json_encode($notification->toDatabase($seller)).serialize($notification).$rendered
            .implode(' ', array_merge($mail->introLines, $mail->outroLines));

        foreach ([$key->code, $key->code_hash, 'Camille', 'Acheteuse', 'camille.acheteuse@example.test'] as $secret) {
            $this->assertStringNotContainsString($secret, $payload);
        }
        $this->assertStringContainsString('Alpha', $rendered);
        $this->assertStringContainsString('10,00 €', $rendered);
    }

    public function test_the_bell_lists_only_the_seller_notifications_and_can_mark_them_read(): void
    {
        $seller = User::factory()->seller()->create();
        $other = User::factory()->seller()->create();
        $unread = $this->notificationFor($seller, 'Alpha', 1);
        $read = $this->notificationFor($seller, 'Beta', 2);
        $read->markAsRead();
        $theirs = $this->notificationFor($other, 'Autre', 3);
        $lines = array_map(fn (int $i): array => ['game' => "Jeu $i", 'launcher' => 'Steam', 'price' => 10.0], range(1, 5));
        $seller->notifyNow(new SaleNotification(9, $lines));
        $seller->notifications()->where('order_id', 9)->firstOrFail()->forceFill(['created_at' => now()->addSeconds(9)])->save();

        $props = $this->props($this->actingAs($seller)->get(route('seller.stats')))['sellerNotifications'];
        $this->assertSame(2, $props['unread']);
        $this->assertCount(3, $props['items']);
        $this->assertCount(3, $props['items'][0]['lines']);
        $this->assertSame(2, $props['items'][0]['more']);

        $this->assertNull($this->props($this->actingAs(User::factory()->create())->get('/profile'))['sellerNotifications']);

        $this->actingAs($seller)->patch(route('seller.notifications.read', $unread->id))
            ->assertRedirect(route('seller.keys.index'));
        $this->assertNotNull($unread->fresh()->read_at);
        $this->actingAs($seller)->patch(route('seller.notifications.read', $theirs->id))->assertNotFound();

        $this->actingAs($seller)->post(route('seller.notifications.read-all'))->assertRedirect();
        $this->assertSame(0, $seller->unreadNotifications()->count());
        $this->assertSame(1, $other->unreadNotifications()->count());

        $this->actingAs(User::factory()->create())->post(route('seller.notifications.read-all'))->assertForbidden();
    }

    public function test_a_seller_can_turn_sale_emails_off_and_on_but_a_buyer_cannot(): void
    {
        $seller = User::factory()->seller()->create();

        $this->actingAs($seller)->patch(route('profile.notifications.update'), ['sale_emails_enabled' => false])
            ->assertRedirect(route('profile.edit'))
            ->assertSessionHas('success');
        $this->assertFalse($seller->fresh()->sale_emails_enabled);

        $this->patch(route('profile.notifications.update'), ['sale_emails_enabled' => true]);
        $this->assertTrue($seller->fresh()->sale_emails_enabled);
        $this->patch(route('profile.notifications.update'), [])->assertSessionHasErrors('sale_emails_enabled');

        $this->actingAs(User::factory()->create())->patch(route('profile.notifications.update'), ['sale_emails_enabled' => false])
            ->assertForbidden();
    }

    public function test_closing_an_account_removes_its_notifications(): void
    {
        $seller = User::factory()->seller()->create();
        $this->notificationFor($seller, 'Alpha', 1);

        app(UserAccountService::class)->close($seller);

        $this->assertSame(0, DatabaseNotification::query()->count());
    }

    private function notificationFor(User $seller, string $game, int $orderId): DatabaseNotification
    {
        $notification = new SaleNotification($orderId, [['game' => $game, 'launcher' => 'Steam', 'price' => 10.0]]);
        $seller->notifyNow($notification);

        $stored = $seller->notifications()->where('order_id', $orderId)->firstOrFail();
        $stored->forceFill(['created_at' => now()->addSeconds($orderId)])->save();

        return $stored;
    }
}
