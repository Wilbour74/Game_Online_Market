<?php

namespace Tests\Feature;

use App\Enums\GameKeyStatus;
use App\Enums\KeyReportStatus;
use App\Models\GamesKeys;
use App\Models\KeyReport;
use App\Models\KeyReportMessage;
use App\Models\Order;
use App\Models\PaymentCheckout;
use App\Models\User;
use App\Services\DisputeService;
use App\Services\SalesStatistics;
use App\Services\SellerReputation;
use App\Services\StripePaymentService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Mockery\MockInterface;
use Stripe\Exception\InvalidRequestException;
use Tests\Support\BuildsSales;
use Tests\TestCase;

class DisputeTest extends TestCase
{
    use BuildsSales, RefreshDatabase;

    private int $paymentCount = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Carbon::setTestNow('2026-11-28 12:00:00');
        CarbonImmutable::setTestNow('2026-11-28 12:00:00');
        Storage::fake(KeyReport::DISK);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    /**
     * Un litige ouvert, avec sa commande payée (15 € la ligne) et son paiement
     * Stripe. `$seller` null : stock ggdeals.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function dispute(?User $seller = null, array $attributes = [], float $price = 15.0): KeyReport
    {
        $buyer = User::factory()->create();
        $key = GamesKeys::factory()->sold()->create(['user_id' => $seller?->id]);
        $order = $this->paidOrder([[$key, $price]], now()->subDays(2), $buyer);

        PaymentCheckout::query()->create([
            'user_id' => $buyer->id,
            'order_id' => $order->id,
            'stripe_session_id' => 'cs_test_'.++$this->paymentCount,
            'stripe_payment_intent_id' => 'pi_test_'.$this->paymentCount,
            'total_price' => $price,
            'status' => 'paid',
            'expires_at' => now()->addHour(),
        ]);

        return KeyReport::factory()->create([
            'order_id' => $order->id,
            'game_key_id' => $key->id,
            'buyer_id' => $buyer->id,
            'seller_id' => $seller?->id,
            ...$attributes,
        ]);
    }

    private function fakeStripe(): MockInterface
    {
        return $this->mock(StripePaymentService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('isConfigured')->andReturn(true);
        });
    }

    private function expectRefund(MockInterface $stripe, KeyReport $report, int $cents = 1500, string $refundId = 're_test_1'): void
    {
        $paymentIntent = PaymentCheckout::query()->where('order_id', $report->order_id)->value('stripe_payment_intent_id');

        $stripe->shouldReceive('refund')
            ->once()
            ->with($paymentIntent, $cents, 'key-report-refund-'.$report->id)
            ->andReturn($refundId);
    }

    private function seller(): User
    {
        return User::factory()->seller()->create();
    }

    // --- Droits ------------------------------------------------------------

    public function test_a_seller_only_sees_his_own_disputes_without_key_code_or_refund_id(): void
    {
        $seller = $this->seller();
        $mine = $this->dispute($seller);
        $this->dispute($seller);
        $this->dispute($seller, ['status' => KeyReportStatus::REFUNDED, 'resolved_at' => now(), 'stripe_refund_id' => 're_secret']);
        $this->dispute($this->seller());
        $this->dispute(null);

        $response = $this->actingAs($seller)->get('/seller/disputes')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Seller/Disputes/Index')
                ->has('disputes.data', 3)
                ->where('dispute_counts.seller', 2));

        $this->assertNoKeyCodeIn($response, $mine->gameKey);
        $this->assertStringNotContainsString('re_secret', $response->getContent());
    }

    public function test_roles_are_split_on_the_dispute_routes(): void
    {
        $this->fakeStripe()->shouldNotReceive('refund');
        $seller = $this->seller();
        $buyer = User::factory()->create();
        $admin = User::factory()->admin()->create();
        $others = [$this->dispute($this->seller()), $this->dispute(null)];

        $this->get('/seller/disputes')->assertRedirect('/login');
        $this->get('/admin/disputes')->assertRedirect('/login');
        $this->actingAs($buyer)->get('/seller/disputes')->assertForbidden();

        foreach ($others as $report) {
            $this->actingAs($seller)->post("/seller/disputes/{$report->id}/refund")->assertForbidden();
            $this->actingAs($seller)->post("/seller/disputes/{$report->id}/contest", ['message' => 'Non.'])->assertForbidden();
            $this->actingAs($seller)->post("/seller/disputes/{$report->id}/replace", ['code' => 'NEW-CODE-1'])->assertForbidden();
            $this->actingAs($admin)->post("/seller/disputes/{$report->id}/contest", ['message' => 'Non.'])->assertForbidden();
            $this->assertSame(KeyReportStatus::OPEN, $report->fresh()->status);
        }

        $contested = $this->dispute($this->seller(), ['status' => KeyReportStatus::SELLER_REPLIED]);
        $this->actingAs($contested->seller)->get('/admin/disputes')->assertForbidden();
        $this->actingAs($contested->seller)->post("/admin/disputes/{$contested->id}/refund")->assertForbidden();
        $this->actingAs($contested->seller)->post("/admin/disputes/{$contested->id}/reject", ['reason' => 'x'])->assertForbidden();
        $this->actingAs($contested->buyer)->post("/admin/disputes/{$contested->id}/refund")->assertForbidden();
    }

    // --- Remplacement ------------------------------------------------------

    public function test_the_seller_replaces_the_key_and_the_order_gets_the_new_code(): void
    {
        $seller = $this->seller();
        $report = $this->dispute($seller);
        $oldHash = $report->gameKey->code_hash;

        $this->actingAs($seller)->post("/seller/disputes/{$report->id}/replace", ['code' => 'abcd-1234-WXYZ'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $report->refresh();
        $key = $report->gameKey->fresh();

        $this->assertSame(KeyReportStatus::REPLACED, $report->status);
        $this->assertNotNull($report->resolved_at);
        $this->assertSame('abcd-1234-WXYZ', $key->code);
        $this->assertNotSame($oldHash, $key->code_hash);
        $this->assertSame(GameKeyStatus::SOLD, $key->status);
        $this->assertStringNotContainsString('1234', $report->messages()->sole()->body);

        // Résolu : plus de second remplacement.
        $this->actingAs($seller)->post("/seller/disputes/{$report->id}/replace", ['code' => 'NEW-CODE-1'])->assertForbidden();

        // L'acheteur voit le nouveau code, peut le signaler une fois, et l'ancien signalement reste listé.
        $form = "/profile/orders/{$report->order_id}/keys/{$key->id}/report";
        $this->actingAs($report->buyer)->get("/profile/orders/{$report->order_id}")
            ->assertInertia(fn (Assert $page) => $page
                ->where('order.lines.0.can_report', true)
                ->where('order.lines.0.report.status', 'replaced')
                ->where('order.lines.0.code', 'abcd-1234-WXYZ'));
        $this->actingAs($report->buyer)->post($form, ['reason' => 'invalid', 'description' => 'Le nouveau code est invalide aussi.'])
            ->assertSessionHasNoErrors();
        $this->actingAs($report->buyer)->post($form, ['reason' => 'invalid', 'description' => 'Encore.'])
            ->assertSessionHasErrors('report');
        $this->assertSame(2, KeyReport::query()->where('game_key_id', $key->id)->count());
    }

    public function test_the_replacement_code_must_be_new_and_valid(): void
    {
        $seller = $this->seller();
        $report = $this->dispute($seller);
        GamesKeys::factory()->create(['code' => 'AAAA-BBBB-CCCC']);

        foreach (['aaaa bbbb cccc', 'AAAABBBBCCCC', strtolower($report->gameKey->code), '', ' - _ ', str_repeat('A', 65)] as $code) {
            $this->actingAs($seller)->post("/seller/disputes/{$report->id}/replace", ['code' => $code])
                ->assertSessionHasErrors('code');
        }

        $report->refresh();
        $this->assertSame(KeyReportStatus::OPEN, $report->status);
        $this->assertSame(0, $report->messages()->count());
    }

    public function test_a_replacement_cannot_reuse_a_code_already_reported_on_the_key(): void
    {
        $seller = $this->seller();
        $report = $this->dispute($seller);
        $firstCode = $report->gameKey->code;

        $this->actingAs($seller)->post("/seller/disputes/{$report->id}/replace", ['code' => 'XXXX-1111-YYYY'])
            ->assertSessionHasNoErrors();

        $second = KeyReport::factory()->create([
            'order_id' => $report->order_id,
            'game_key_id' => $report->game_key_id,
            'buyer_id' => $report->buyer_id,
            'seller_id' => $seller->id,
            'key_code_hash' => $report->gameKey->fresh()->code_hash,
        ]);

        $this->actingAs($seller)->post("/seller/disputes/{$second->id}/replace", ['code' => $firstCode])
            ->assertSessionHasErrors('code');

        $this->assertSame(KeyReportStatus::OPEN, $second->fresh()->status);
    }

    // --- Contestation ------------------------------------------------------

    public function test_the_seller_contests_and_the_dispute_goes_to_the_admin(): void
    {
        $seller = $this->seller();
        $report = $this->dispute($seller);

        $this->actingAs($seller)->post("/seller/disputes/{$report->id}/contest", ['message' => ''])->assertSessionHasErrors('message');
        $this->assertSame(KeyReportStatus::OPEN, $report->fresh()->status);

        $this->actingAs($seller)->post("/seller/disputes/{$report->id}/contest", ['message' => 'La clé a été livrée et fonctionne.'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $report->refresh();
        $this->assertSame(KeyReportStatus::SELLER_REPLIED, $report->status);
        $this->assertNull($report->resolved_at);
        $this->assertStringContainsString('La clé a été livrée et fonctionne.', $report->messages()->sole()->body);

        $this->actingAs(User::factory()->admin()->create())->get('/admin/disputes')
            ->assertInertia(fn (Assert $page) => $page
                ->has('disputes.data', 1)
                ->where('disputes.data.0.id', $report->id)
                ->where('disputes.data.0.is_contested', true));

        // Une fois contesté, le vendeur ne répond plus : l'admin tranche.
        $this->actingAs($seller)->post("/seller/disputes/{$report->id}/refund")->assertForbidden();
    }

    // --- Remboursement Stripe ----------------------------------------------

    public function test_the_seller_refund_calls_stripe_once_for_the_line_and_its_fee_share(): void
    {
        config(['services.service_fee.percent' => 8, 'services.service_fee.min' => 0]);
        $seller = $this->seller();
        $report = $this->dispute($seller, [], 15);
        $report->order->update(['service_fee' => 1.20]);
        // `once()` : un second appel à Stripe ferait échouer le test.
        $this->expectRefund($this->fakeStripe(), $report, 1620, 're_abc');

        $this->actingAs($seller)->post("/seller/disputes/{$report->id}/refund")
            ->assertSessionHas('success', 'L’acheteur est remboursé par Stripe.');
        // Double clic : litige déjà traité, accès refusé sans nouvel appel Stripe.
        $this->actingAs($seller)->post("/seller/disputes/{$report->id}/refund")->assertForbidden();

        $report->refresh();
        $this->assertSame(KeyReportStatus::REFUNDED, $report->status);
        $this->assertSame('re_abc', $report->stripe_refund_id);
        $this->assertNotNull($report->resolved_at);
        $this->assertSame(1, $report->messages()->count());
        $this->assertSame(KeyReportMessage::SELLER, $report->messages()->sole()->author_role);
    }

    public function test_a_refund_is_idempotent_at_the_service_level(): void
    {
        $report = $this->dispute($this->seller());
        $this->expectRefund($this->fakeStripe(), $report);
        $service = app(DisputeService::class);

        $this->assertTrue($service->refund($report, KeyReportMessage::ADMIN, null));
        // Même litige « ouvert » en mémoire : la seconde relit sous verrou.
        $this->assertFalse($service->refund($report, KeyReportMessage::ADMIN, null));
        $this->assertSame(1, $report->messages()->count());

        // Un identifiant de remboursement déjà stocké clôt sans rappeler Stripe.
        $stored = $this->dispute($this->seller(), ['stripe_refund_id' => 're_already']);
        $this->assertFalse($service->refund($stored, KeyReportMessage::ADMIN, null));
        $this->assertSame(KeyReportStatus::REFUNDED, $stored->fresh()->status);
        $this->assertSame('re_already', $stored->fresh()->stripe_refund_id);
    }

    public function test_without_stripe_the_dispute_is_never_marked_refunded(): void
    {
        config(['services.stripe.secret' => '']);
        $seller = $this->seller();
        $report = $this->dispute($seller);
        $contested = $this->dispute($this->seller(), ['status' => KeyReportStatus::SELLER_REPLIED]);

        $this->actingAs($seller)->post("/seller/disputes/{$report->id}/refund")->assertSessionHas('error');
        $this->actingAs(User::factory()->admin()->create())->post("/admin/disputes/{$contested->id}/refund")->assertSessionHas('error');

        $report->refresh();
        $this->assertSame(KeyReportStatus::OPEN, $report->status);
        $this->assertNull($report->stripe_refund_id);
        $this->assertNull($report->resolved_at);
        $this->assertSame(0, $report->messages()->count());
        $this->assertSame(KeyReportStatus::SELLER_REPLIED, $contested->fresh()->status);
        $this->assertNull($contested->fresh()->stripe_refund_id);
    }

    public function test_a_stripe_error_or_a_missing_payment_leaves_the_dispute_unresolved(): void
    {
        if (! class_exists(InvalidRequestException::class)) {
            $this->markTestSkipped('Le SDK Stripe n’est pas installé dans cet environnement.');
        }

        $seller = $this->seller();
        $refused = $this->dispute($seller);
        $unpaid = $this->dispute($seller);
        PaymentCheckout::query()->where('order_id', $unpaid->order_id)->delete();
        $this->fakeStripe()->shouldReceive('refund')->once()->andThrow(new InvalidRequestException('Charge already refunded.'));

        $this->actingAs($seller)->post("/seller/disputes/{$refused->id}/refund")
            ->assertSessionHas('error', 'Stripe a refusé le remboursement : Charge already refunded.');
        $this->actingAs($seller)->post("/seller/disputes/{$unpaid->id}/refund")->assertSessionHas('error');

        foreach ([$refused, $unpaid] as $report) {
            $this->assertSame(KeyReportStatus::OPEN, $report->fresh()->status);
            $this->assertNull($report->fresh()->stripe_refund_id);
        }
    }

    public function test_refunding_every_line_gives_back_exactly_what_was_paid(): void
    {
        config(['services.service_fee.percent' => 8, 'services.service_fee.min' => 0]);
        $seller = $this->seller();
        $buyer = User::factory()->create();
        $keys = GamesKeys::factory()->sold()->count(3)->create(['user_id' => $seller->id]);
        $order = $this->paidOrder([[$keys[0], 3.33], [$keys[1], 3.33], [$keys[2], 3.34]], now()->subDays(2), $buyer);
        $order->update(['service_fee' => 1.00]);

        $reports = $keys->map(fn (GamesKeys $key): KeyReport => KeyReport::factory()->withStatus(KeyReportStatus::REFUNDED)->create([
            'order_id' => $order->id,
            'game_key_id' => $key->id,
            'buyer_id' => $buyer->id,
            'seller_id' => $seller->id,
        ]));

        $service = app(DisputeService::class);
        $amounts = $reports->map(fn (KeyReport $report): int => $service->refundCents($report));

        // 1000 + 100 = 1100 centimes payés : 333 + 33, 333 + 33, 334 + 34 (reste sur la dernière ligne).
        $this->assertSame([366, 366, 368], $amounts->all());
        $this->assertSame(1100, $amounts->sum());
        $this->assertSame($amounts->all(), array_values($service->refundCentsFor($reports)));

        // Un changement de frais après paiement ne bouge pas le remboursement.
        config(['services.service_fee.percent' => 50, 'services.service_fee.min' => 5]);
        $this->assertSame(366, $service->refundCents($reports[0]));
    }

    // --- Échéance ----------------------------------------------------------

    public function test_unanswered_disputes_are_refunded_once_the_72_hours_are_over(): void
    {
        $event = collect(app(Schedule::class)->events())
            ->first(fn (Event $event): bool => str_contains((string) $event->command, 'disputes:expire'));
        $this->assertNotNull($event);
        $this->assertSame('0 * * * *', $event->expression);

        $report = $this->dispute($this->seller(), ['respond_before' => now()->addHours(72)]);
        $past = ['respond_before' => now()->subDay()];
        $contested = $this->dispute($this->seller(), [...$past, 'status' => KeyReportStatus::SELLER_REPLIED]);
        $replaced = $this->dispute($this->seller(), [...$past, 'status' => KeyReportStatus::REPLACED]);
        $this->expectRefund($this->fakeStripe(), $report, 1500, 're_auto');

        // Avant l'échéance : rien.
        Carbon::setTestNow(now()->addHours(71));
        $this->artisan('disputes:expire')->assertSuccessful();
        $this->assertSame(KeyReportStatus::OPEN, $report->fresh()->status);

        // Après : remboursé par le système ; contestés et résolus intacts.
        Carbon::setTestNow(now()->addHours(2));
        $this->artisan('disputes:expire')->expectsOutput('1 litige(s) remboursé(s).')->assertSuccessful();

        $report->refresh();
        $this->assertSame(KeyReportStatus::REFUNDED, $report->status);
        $this->assertSame('re_auto', $report->stripe_refund_id);
        $this->assertSame(KeyReportMessage::SYSTEM, $report->messages()->sole()->author_role);
        $this->assertSame(KeyReportStatus::SELLER_REPLIED, $contested->fresh()->status);
        $this->assertSame(KeyReportStatus::REPLACED, $replaced->fresh()->status);

        // Une seconde passe ne rembourse pas deux fois (`once()` côté Stripe).
        $this->artisan('disputes:expire')->expectsOutput('0 litige(s) remboursé(s).')->assertSuccessful();
    }

    public function test_a_zero_euro_line_is_closed_by_the_command_without_stripe(): void
    {
        $this->fakeStripe()->shouldNotReceive('refund');
        $report = $this->dispute($this->seller(), ['respond_before' => now()->subMinute()], 0.0);

        $this->artisan('disputes:expire')->assertSuccessful();

        $report->refresh();
        $this->assertSame(KeyReportStatus::REFUNDED, $report->status);
        $this->assertNull($report->stripe_refund_id);
    }

    public function test_an_error_on_one_dispute_does_not_stop_the_others(): void
    {
        $broken = $this->dispute($this->seller(), ['respond_before' => now()->subMinutes(2)]);
        $healthy = $this->dispute($this->seller(), ['respond_before' => now()->subMinute()]);

        $stripe = $this->fakeStripe();
        $stripe->shouldReceive('refund')
            ->once()
            ->with('pi_test_1', 1500, 'key-report-refund-'.$broken->id)
            ->andThrow(new \RuntimeException('boom'));
        $this->expectRefund($stripe, $healthy, 1500, 're_ok');

        $this->artisan('disputes:expire')->assertFailed();

        $this->assertSame(KeyReportStatus::OPEN, $broken->fresh()->status);
        $this->assertSame(KeyReportStatus::REFUNDED, $healthy->fresh()->status);
    }

    public function test_the_command_fails_without_stripe_and_keeps_the_dispute_open(): void
    {
        config(['services.stripe.secret' => '']);
        $report = $this->dispute($this->seller(), ['respond_before' => now()->subMinute()]);

        $this->artisan('disputes:expire')->assertFailed();

        $this->assertSame(KeyReportStatus::OPEN, $report->fresh()->status);
        $this->assertNull($report->fresh()->stripe_refund_id);
    }

    public function test_the_command_then_a_click_or_a_late_answer_does_not_refund_twice(): void
    {
        $report = $this->dispute($this->seller(), ['respond_before' => now()->subMinute()]);
        $this->expectRefund($this->fakeStripe(), $report);

        $this->artisan('disputes:expire')->assertSuccessful();

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->post("/admin/disputes/{$report->id}/refund")->assertForbidden();
        $this->assertFalse(app(DisputeService::class)->refund($report, KeyReportMessage::ADMIN, $admin));
        $this->assertSame(1, $report->messages()->count());

        // Réponse du vendeur arrivée avant la commande : l'objet en mémoire est périmé, la relecture sous verrou l'emporte.
        $late = $this->dispute($this->seller(), ['respond_before' => now()->subMinute()]);
        KeyReport::query()->whereKey($late->id)->update(['status' => KeyReportStatus::SELLER_REPLIED]);

        $this->assertFalse(app(DisputeService::class)->refundIfExpired($late->id));
        $this->assertSame(KeyReportStatus::SELLER_REPLIED, $late->fresh()->status);
    }

    // --- Arbitrage admin ---------------------------------------------------

    public function test_the_admin_lists_contested_expired_and_stock_disputes_then_the_resolved_ones(): void
    {
        $seller = User::factory()->seller()->create(['name' => 'Camille Durand']);
        $seller->sellerProfile->update(['pseudo' => 'CamKeys']);
        $contested = $this->dispute($seller, ['status' => KeyReportStatus::SELLER_REPLIED]);
        $expired = $this->dispute($this->seller(), ['respond_before' => now()->subHour()]);
        $stock = $this->dispute(null);
        $this->dispute($this->seller());
        $done = $this->dispute($this->seller(), ['status' => KeyReportStatus::REFUNDED, 'resolved_at' => now(), 'stripe_refund_id' => 're_demo']);
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)->get('/admin/disputes')
            ->assertOk()
            ->assertInertia(function (Assert $page) use ($contested, $expired, $stock): void {
                $page->component('Admin/Disputes/Index')->where('view', 'a-traiter')->has('disputes.data', 3);
                $ids = collect($page->toArray()['props']['disputes']['data'])->pluck('id')->all();
                $this->assertEqualsCanonicalizing([$contested->id, $expired->id, $stock->id], $ids);
            });
        // Le pseudo public, jamais le nom du compte.
        $this->assertStringContainsString('CamKeys', $response->getContent());
        $this->assertStringNotContainsString('Durand', $response->getContent());

        $this->actingAs($admin)->get('/admin/disputes?vue=traites')
            ->assertInertia(fn (Assert $page) => $page
                ->where('view', 'traites')
                ->has('disputes.data', 1)
                ->where('disputes.data.0.id', $done->id)
                ->where('disputes.data.0.stripe_refund_id', 're_demo')
                ->where('disputes.data.0.can_arbitrate', false));
    }

    public function test_the_admin_refunds_a_contested_dispute_and_a_stock_dispute(): void
    {
        $admin = User::factory()->admin()->create();
        $contested = $this->dispute($this->seller(), ['status' => KeyReportStatus::SELLER_REPLIED]);
        $stock = $this->dispute(null);
        $stripe = $this->fakeStripe();
        $this->expectRefund($stripe, $contested, 1500, 're_admin');
        $this->expectRefund($stripe, $stock, 1500, 're_stock');

        $this->actingAs($admin)->post("/admin/disputes/{$contested->id}/refund")->assertSessionHas('success');
        $this->actingAs($admin)->post("/admin/disputes/{$stock->id}/refund")->assertSessionHas('success');

        $this->assertSame(KeyReportStatus::REFUNDED, $contested->fresh()->status);
        $this->assertSame('re_admin', $contested->fresh()->stripe_refund_id);
        $this->assertSame(KeyReportMessage::ADMIN, $contested->messages()->sole()->author_role);
        $this->assertSame(KeyReportStatus::REFUNDED, $stock->fresh()->status);
    }

    public function test_the_admin_rejects_with_a_reason_both_sides_can_read(): void
    {
        $admin = User::factory()->admin()->create();
        $report = $this->dispute($this->seller(), ['status' => KeyReportStatus::SELLER_REPLIED]);

        $this->actingAs($admin)->post("/admin/disputes/{$report->id}/reject", ['reason' => ''])->assertSessionHasErrors('reason');
        $this->assertSame(KeyReportStatus::SELLER_REPLIED, $report->fresh()->status);

        $this->actingAs($admin)->post("/admin/disputes/{$report->id}/reject", ['reason' => 'La clé est valide sur Steam.'])
            ->assertSessionHas('success');

        $report->refresh();
        $this->assertSame(KeyReportStatus::REJECTED, $report->status);
        $this->assertNotNull($report->resolved_at);
        $this->assertNull($report->stripe_refund_id);

        $this->actingAs($report->buyer)->get("/profile/reports/{$report->id}")
            ->assertInertia(fn (Assert $page) => $page->where('report.history.1.body', 'Signalement rejeté : La clé est valide sur Steam.'));
        $this->actingAs($report->seller)->get('/seller/disputes')
            ->assertInertia(fn (Assert $page) => $page->where('disputes.data.0.history.1.body', 'Signalement rejeté : La clé est valide sur Steam.'));
    }

    public function test_the_admin_asks_the_seller_for_a_replacement_once_with_72_hours(): void
    {
        $admin = User::factory()->admin()->create();
        $report = $this->dispute($this->seller(), ['status' => KeyReportStatus::SELLER_REPLIED, 'respond_before' => now()->subHour()]);

        $this->actingAs($admin)->post("/admin/disputes/{$report->id}/request-replacement", ['note' => 'Envoie un code valide.'])
            ->assertSessionHas('success');

        $report->refresh();
        $this->assertSame(KeyReportStatus::OPEN, $report->status);
        $this->assertTrue($report->respond_before->equalTo(now()->addHours(72)));
        $this->assertStringContainsString('Envoie un code valide.', $report->messages()->sole()->body);
        $this->actingAs($report->seller)->get('/seller/disputes')->assertInertia(fn (Assert $page) => $page->where('disputes.data.0.can_respond', true));

        // Une seule demande : ensuite l'admin ne peut plus que rembourser ou rejeter.
        $report->update(['status' => KeyReportStatus::SELLER_REPLIED]);
        $this->actingAs($admin)->post("/admin/disputes/{$report->id}/request-replacement")->assertSessionHas('error');
        $this->assertSame(1, $report->messages()->count());

        // Impossible sur le stock ggdeals.
        $stock = $this->dispute(null);
        $this->actingAs($admin)->post("/admin/disputes/{$stock->id}/request-replacement")->assertSessionHas('error');
        $this->assertSame(0, $stock->messages()->count());
    }

    public function test_the_admin_replaces_a_ggdeals_stock_key_but_not_a_seller_key(): void
    {
        $admin = User::factory()->admin()->create();
        $stock = $this->dispute(null);
        $seller = $this->dispute($this->seller(), ['status' => KeyReportStatus::SELLER_REPLIED]);

        $this->actingAs($admin)->post("/admin/disputes/{$seller->id}/replace", ['code' => 'ADMIN-CODE-1'])->assertForbidden();
        $this->assertSame(KeyReportStatus::SELLER_REPLIED, $seller->fresh()->status);

        $this->actingAs($admin)->post("/admin/disputes/{$stock->id}/replace", ['code' => 'ADMIN-CODE-1'])->assertSessionHasNoErrors();
        $this->assertSame(KeyReportStatus::REPLACED, $stock->fresh()->status);
        $this->assertSame('ADMIN-CODE-1', $stock->gameKey->fresh()->code);

        // Même contrôle d'unicité que pour un vendeur.
        $another = $this->dispute(null);
        $this->actingAs($admin)->post("/admin/disputes/{$another->id}/replace", ['code' => 'admin code 1'])->assertSessionHasErrors('code');
    }

    public function test_a_resolved_dispute_cannot_be_arbitrated_again(): void
    {
        $admin = User::factory()->admin()->create();
        $report = $this->dispute($this->seller(), ['status' => KeyReportStatus::REJECTED, 'resolved_at' => now()]);
        $this->fakeStripe()->shouldNotReceive('refund');

        $this->actingAs($admin)->post("/admin/disputes/{$report->id}/refund")->assertForbidden();
        $this->actingAs($admin)->post("/admin/disputes/{$report->id}/reject", ['reason' => 'x'])->assertForbidden();
        $this->actingAs($admin)->post("/admin/disputes/{$report->id}/request-replacement")->assertForbidden();
    }

    // --- Effets du remboursement -------------------------------------------

    public function test_a_refunded_key_leaves_the_sales_revenue_and_the_order_code(): void
    {
        $seller = $this->seller();
        $kept = $this->dispute($seller, ['status' => KeyReportStatus::REPLACED, 'resolved_at' => now()]);
        $open = $this->dispute($seller);
        $refunded = $this->dispute($seller);

        $statistics = app(SalesStatistics::class);
        $before = $statistics->forSeller($seller, 30);
        $this->assertSame(45.0, $before['summary']['revenue']);
        $this->assertSame(3, $before['summary']['keys_sold']);

        $this->expectRefund($this->fakeStripe(), $refunded);
        $this->actingAs($seller)->post("/seller/disputes/{$refunded->id}/refund")->assertSessionHas('success');

        $after = $statistics->forSeller($seller, 30);
        $this->assertSame(30.0, $after['summary']['revenue']);
        $this->assertSame(2, $after['summary']['keys_sold']);
        $this->assertSame(2, GamesKeys::query()->countedAsSales()->where('user_id', $seller->id)->count());
        $this->assertSame(1, GamesKeys::query()->countedAsSales()->whereKey($kept->game_key_id)->count());
        $this->assertSame(1, GamesKeys::query()->countedAsSales()->whereKey($open->game_key_id)->count());
        $this->assertSame(2, app(SellerReputation::class)->forSellers([$seller->id])[$seller->id]['sales_count']);
        $this->assertSame(30.0, $statistics->forAdmin(30)['summary']['sales_volume']);

        // La commande reste payée, mais le code remboursé n'est plus montré à l'acheteur.
        $this->assertTrue(Order::query()->findOrFail($refunded->order_id)->isPaid());
        $response = $this->actingAs($refunded->buyer)->get("/profile/orders/{$refunded->order_id}")
            ->assertInertia(fn (Assert $page) => $page->where('order.lines.0.code', null)->where('order.lines.0.can_report', false));
        $this->assertStringNotContainsString($refunded->gameKey->code, $response->getContent());
    }

    // --- Policy ------------------------------------------------------------

    public function test_the_policy_abilities_are_split_by_role(): void
    {
        $seller = $this->seller();
        $report = $this->dispute($seller);
        $stock = $this->dispute(null);
        $admin = User::factory()->admin()->create();
        $other = $this->seller();

        $this->assertTrue($seller->can('respond', $report));
        $this->assertFalse($other->can('respond', $report));
        $this->assertFalse($admin->can('respond', $report));
        $this->assertFalse($seller->can('respond', $stock));
        $this->assertFalse($report->buyer->can('respond', $report));

        $this->assertTrue($admin->can('arbitrate', $report));
        $this->assertTrue($admin->can('arbitrate', $stock));
        $this->assertFalse($seller->can('arbitrate', $report));
        $this->assertFalse($report->buyer->can('arbitrate', $report));

        $this->assertTrue($admin->can('viewAny', KeyReport::class));
        $this->assertFalse($seller->can('viewAny', KeyReport::class));

        $this->assertTrue($report->buyer->can('view', $report));
        $this->assertFalse($seller->can('view', $report));
        $this->assertTrue($seller->can('viewScreenshot', $report));
        $this->assertTrue($admin->can('viewScreenshot', $report));
        $this->assertFalse($other->can('viewScreenshot', $report));

        $report->update(['status' => KeyReportStatus::REJECTED]);
        $this->assertFalse($seller->fresh()->can('respond', $report->fresh()));
        $this->assertFalse($admin->can('arbitrate', $report->fresh()));
    }
}
