<?php

namespace Tests\Feature;

use App\Enums\Launcher;
use App\Models\Games;
use App\Models\GamesKeys;
use App\Models\PaymentCheckout;
use App\Models\User;
use App\Notifications\Channels\OrderDatabaseChannel;
use App\Notifications\SaleNotification;
use App\Services\PaymentCheckoutService;
use App\Services\SaleNotifier;
use App\Services\StripePaymentService;
use App\Services\UserAccountService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Notifications\Events\NotificationSending;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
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
        $buyer = User::factory()->create(['name' => 'Camille Acheteuse']);

        $checkout = $this->checkout([
            [$this->key($first, 'Alpha'), 12.50],
            [$this->key($first, 'Beta', Launcher::GOG), 7.00],
            [$this->key($second, 'Gamma', Launcher::EPIC), 20.00],
            [GamesKeys::factory()->create(), 5.00],
        ], $buyer);

        $this->complete($checkout);

        Notification::assertSentToTimes($first, SaleNotification::class, 1);
        Notification::assertSentToTimes($second, SaleNotification::class, 1);
        Notification::assertCount(2);

        Notification::assertSentTo($first, SaleNotification::class, function (SaleNotification $notification) use ($checkout): bool {
            $this->assertSame($checkout->fresh()->order_id, $notification->orderId);
            $this->assertSame([
                ['game' => 'Alpha', 'launcher' => 'Steam', 'price' => 12.5],
                ['game' => 'Beta', 'launcher' => 'GOG', 'price' => 7.0],
            ], $notification->lines);
            $this->assertSame(19.5, $notification->earnings());

            return true;
        });
        Notification::assertSentTo($second, SaleNotification::class, fn (SaleNotification $notification): bool => $notification->earnings() === 20.0
            && $notification->lines[0]['launcher'] === 'Epic Games');
    }

    public function test_stock_keys_without_a_seller_notify_nobody(): void
    {
        Notification::fake();

        $this->complete($this->checkout([[GamesKeys::factory()->create(), 9.00]]));

        Notification::assertNothingSent();
    }

    public function test_a_closed_seller_account_is_not_notified(): void
    {
        Notification::fake();
        $seller = User::factory()->seller()->create();
        $key = $this->key($seller, 'Alpha');
        $checkout = $this->checkout([[$key, 10.0]]);
        $seller->forceFill(['anonymized_at' => now()])->save();

        $this->complete($checkout);

        Notification::assertNothingSent();
    }

    public function test_a_second_webhook_for_the_same_order_sends_nothing_more(): void
    {
        $seller = User::factory()->seller()->create();
        $checkout = $this->checkout([[$this->key($seller, 'Alpha'), 10.0]]);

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

    public function test_the_notifier_never_creates_a_second_notification_for_the_same_order(): void
    {
        $seller = User::factory()->seller()->create();
        $order = $this->paidOrder([[$this->key($seller, 'Alpha'), 10.0]]);

        $notifier = app(SaleNotifier::class);
        $notifier->notifyOrder($order);
        $notifier->notifyOrder($order);

        $this->assertSame(1, $seller->notifications()->count());
        $this->assertSame($order->id, $seller->notifications()->firstOrFail()->order_id);
    }

    public function test_the_database_refuses_a_duplicate_for_the_same_order(): void
    {
        $seller = User::factory()->seller()->create();
        $order = $this->paidOrder([[$this->key($seller, 'Alpha'), 10.0]]);
        $notification = SaleNotification::forSeller($order, $seller);

        $seller->notifyNow($notification);

        $this->expectException(QueryException::class);
        $seller->notifyNow($notification);
    }

    public function test_the_other_completion_paths_do_not_send_twice(): void
    {
        $seller = User::factory()->seller()->create();
        $checkout = $this->checkout([[$this->key($seller, 'Alpha'), 10.0]]);

        $this->complete($checkout);
        $this->complete($checkout->fresh());
        $this->complete($checkout);

        $this->assertSame(1, $seller->notifications()->count());
    }

    public function test_a_failing_seller_does_not_stop_the_others_from_being_notified(): void
    {
        $first = User::factory()->seller()->create();
        $second = User::factory()->seller()->create();
        $third = User::factory()->seller()->create();
        $order = $this->paidOrder([
            [$this->key($first, 'Alpha'), 10.0],
            [$this->key($second, 'Beta'), 10.0],
            [$this->key($third, 'Gamma'), 10.0],
        ]);
        Event::listen(NotificationSending::class, function (NotificationSending $event) use ($first): void {
            if ($event->notifiable->is($first)) {
                throw new \RuntimeException('boom');
            }
        });

        app(SaleNotifier::class)->notifyOrder($order);

        $this->assertSame(0, $first->notifications()->count());
        $this->assertSame(1, $second->notifications()->count());
        $this->assertSame(1, $third->notifications()->count());
    }

    public function test_a_webhook_replay_sends_a_notification_lost_after_the_commit(): void
    {
        $seller = User::factory()->seller()->create();
        $checkout = $this->checkout([[$this->key($seller, 'Alpha'), 10.0]]);
        $this->complete($checkout);
        $seller->notifications()->delete();
        $this->assertSame(0, $seller->notifications()->count());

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

    public function test_a_failing_notification_does_not_cancel_the_payment(): void
    {
        $seller = User::factory()->seller()->create();
        $checkout = $this->checkout([[$this->key($seller, 'Alpha'), 10.0]]);
        $this->mock(SaleNotifier::class, fn (MockInterface $mock) => $mock
            ->shouldReceive('notifyOrder')->once()->andThrow(new \RuntimeException('boom')));

        $this->complete($checkout);

        $this->assertSame('paid', $checkout->fresh()->status);
        $this->assertNotNull($checkout->fresh()->order_id);
    }

    public function test_mail_is_queued_and_the_database_notification_is_stored_at_once(): void
    {
        $seller = User::factory()->seller()->create();
        $order = $this->paidOrder([[$this->key($seller, 'Alpha'), 10.0]]);

        $notification = SaleNotification::forSeller($order, $seller);

        $this->assertInstanceOf(ShouldQueue::class, $notification);
        $this->assertSame(['sync'], array_values($notification->viaConnections()));
        $this->assertSame(
            [OrderDatabaseChannel::class, 'mail'],
            $notification->via($seller),
        );
    }

    public function test_the_email_setting_is_respected(): void
    {
        $seller = User::factory()->seller()->create();
        $order = $this->paidOrder([[$this->key($seller, 'Alpha'), 10.0]]);
        $notification = SaleNotification::forSeller($order, $seller);

        $seller->forceFill(['sale_emails_enabled' => false])->save();

        $this->assertSame(
            [OrderDatabaseChannel::class],
            $notification->via($seller->fresh()),
        );

        $seller->notifyNow($notification);
        $this->assertSame(1, $seller->notifications()->count());
    }

    public function test_the_email_goes_through_the_queue_and_is_skipped_when_disabled(): void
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
        $this->assertSame('Tu as vendu une clé sur ggdeals', $mail->subject);
    }

    public function test_notifications_table_has_its_columns(): void
    {
        $this->assertTrue(Schema::hasColumns('notifications', ['id', 'type', 'notifiable_type', 'notifiable_id', 'data', 'order_id', 'read_at']));
        $this->assertTrue(Schema::hasColumn('users', 'sale_emails_enabled'));
        $this->assertTrue(User::factory()->create()->fresh()->sale_emails_enabled);
    }

    public function test_the_bell_props_list_the_seller_notifications_with_their_unread_count(): void
    {
        $seller = User::factory()->seller()->create();
        $other = User::factory()->seller()->create();
        $this->paidOrder([[$this->key($seller, 'Alpha'), 10.0]]);
        $unread = $this->notificationFor($seller, 'Alpha', 1);
        $read = $this->notificationFor($seller, 'Beta', 2);
        $read->markAsRead();
        $this->notificationFor($other, 'Autre', 3);

        $props = $this->props($this->actingAs($seller)->get(route('seller.stats')))['sellerNotifications'];

        $this->assertSame(1, $props['unread']);
        $this->assertSame([$read->id, $unread->id], array_column($props['items'], 'id'));
        $this->assertSame(['id', 'count', 'earnings', 'lines', 'more', 'read', 'created_at'], array_keys($props['items'][0]));
        $this->assertTrue($props['items'][0]['read']);
        $this->assertFalse($props['items'][1]['read']);
    }

    public function test_the_bell_props_keep_three_lines_and_count_the_others(): void
    {
        $seller = User::factory()->seller()->create();
        $lines = array_map(fn (int $i): array => ['game' => "Jeu $i", 'launcher' => 'Steam', 'price' => 10.0], range(1, 5));
        $seller->notifyNow(new SaleNotification(1, $lines));

        $item = $this->props($this->actingAs($seller)->get(route('seller.stats')))['sellerNotifications']['items'][0];

        $this->assertCount(3, $item['lines']);
        $this->assertSame(2, $item['more']);
    }

    public function test_buyers_and_guests_get_no_bell(): void
    {
        $this->assertNull($this->props($this->get('/login'))['sellerNotifications']);
        $this->assertNull($this->props($this->actingAs(User::factory()->create())->get('/profile'))['sellerNotifications']);
    }

    public function test_mark_all_as_read_only_touches_the_seller_notifications(): void
    {
        $seller = User::factory()->seller()->create();
        $other = User::factory()->seller()->create();
        $this->notificationFor($seller, 'Alpha', 1);
        $this->notificationFor($seller, 'Beta', 2);
        $this->notificationFor($other, 'Autre', 3);

        $this->actingAs($seller)->post(route('seller.notifications.read-all'))->assertRedirect();

        $this->assertSame(0, $seller->unreadNotifications()->count());
        $this->assertSame(1, $other->unreadNotifications()->count());
    }

    public function test_opening_a_notification_marks_it_read_and_lands_on_the_keys(): void
    {
        $seller = User::factory()->seller()->create();
        $other = User::factory()->seller()->create();
        $mine = $this->notificationFor($seller, 'Alpha', 1);
        $theirs = $this->notificationFor($other, 'Autre', 2);

        $this->actingAs($seller)->patch(route('seller.notifications.read', $mine->id))
            ->assertRedirect(route('seller.keys.index'));
        $this->assertNotNull($mine->fresh()->read_at);

        $this->actingAs($seller)->patch(route('seller.notifications.read', $theirs->id))->assertNotFound();
        $this->assertNull($theirs->fresh()->read_at);
    }

    public function test_buyers_cannot_use_the_bell_routes(): void
    {
        $this->post(route('seller.notifications.read-all'))->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->post(route('seller.notifications.read-all'))->assertForbidden();
    }

    public function test_a_seller_can_turn_sale_emails_off_and_on(): void
    {
        $seller = User::factory()->seller()->create();

        $this->actingAs($seller)->patch(route('profile.notifications.update'), ['sale_emails_enabled' => false])
            ->assertRedirect(route('profile.edit'))
            ->assertSessionHas('success');
        $this->assertFalse($seller->fresh()->sale_emails_enabled);
        $this->assertFalse($this->props($this->get('/profile'))['saleEmailsEnabled']);

        $this->patch(route('profile.notifications.update'), ['sale_emails_enabled' => true]);
        $this->assertTrue($seller->fresh()->sale_emails_enabled);
    }

    public function test_the_email_setting_is_validated_and_reserved_to_sellers(): void
    {
        $seller = User::factory()->seller()->create();

        $this->actingAs($seller)->patch(route('profile.notifications.update'), [])
            ->assertSessionHasErrors('sale_emails_enabled');
        $this->actingAs($seller)->patch(route('profile.notifications.update'), ['sale_emails_enabled' => 'peut-être'])
            ->assertSessionHasErrors('sale_emails_enabled');

        $buyer = User::factory()->create();
        $this->actingAs($buyer)->patch(route('profile.notifications.update'), ['sale_emails_enabled' => false])
            ->assertForbidden();
        $this->assertNull($this->props($this->actingAs($buyer)->get('/profile'))['saleEmailsEnabled']);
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
