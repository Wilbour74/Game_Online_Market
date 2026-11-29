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
use Illuminate\Support\Facades\DB;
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

    public function test_a_seller_only_sees_the_disputes_on_his_own_keys(): void
    {
        $seller = $this->seller();
        $mine = $this->dispute($seller);
        $this->dispute($this->seller());
        $this->dispute(null);

        $this->actingAs($seller)->get('/seller/disputes')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Seller/Disputes/Index')
                ->has('disputes.data', 1)
                ->where('disputes.data.0.id', $mine->id)
                ->where('disputes.data.0.can_respond', true));
    }

    public function test_the_seller_list_shows_reason_description_screenshot_and_deadline(): void
    {
        $seller = $this->seller();
        $report = $this->dispute($seller, [
            'description' => 'Steam dit que la clé est déjà utilisée.',
            'screenshot_path' => 'capture.png',
            'respond_before' => now()->addHours(30),
        ]);

        $this->actingAs($seller)->get('/seller/disputes')
            ->assertInertia(fn (Assert $page) => $page
                ->where('disputes.data.0.reason_label', 'Clé invalide')
                ->where('disputes.data.0.description', 'Steam dit que la clé est déjà utilisée.')
                ->where('disputes.data.0.screenshot_url', route('reports.screenshot', $report))
                ->where('disputes.data.0.respond_before', $report->respond_before->toIso8601String())
                ->where('disputes.data.0.refund_amount', 15)
                ->where('disputes.data.0.history.0.author', 'L’acheteur'));
    }

    public function test_the_list_never_exposes_a_key_code(): void
    {
        $seller = $this->seller();
        $report = $this->dispute($seller);

        $response = $this->actingAs($seller)->get('/seller/disputes')->assertOk();

        $this->assertNoKeyCodeIn($response, $report->gameKey);
    }

    public function test_the_seller_menu_counts_the_disputes_waiting_for_him(): void
    {
        $seller = $this->seller();
        $this->dispute($seller);
        $this->dispute($seller);
        $this->dispute($seller, ['status' => KeyReportStatus::SELLER_REPLIED]);
        $this->dispute($this->seller());

        $this->actingAs($seller)->get('/seller/disputes')
            ->assertInertia(fn (Assert $page) => $page->where('dispute_counts.seller', 2));
    }

    public function test_a_buyer_and_a_guest_cannot_reach_the_seller_disputes(): void
    {
        $this->get('/seller/disputes')->assertRedirect('/login');
        $this->actingAs(User::factory()->create())->get('/seller/disputes')->assertForbidden();
    }

    public function test_a_seller_cannot_act_on_the_dispute_of_another_seller_or_of_the_ggdeals_stock(): void
    {
        $this->fakeStripe()->shouldNotReceive('refund');
        $seller = $this->seller();
        $others = [$this->dispute($this->seller()), $this->dispute(null)];

        foreach ($others as $report) {
            $this->actingAs($seller)->post("/seller/disputes/{$report->id}/refund")->assertForbidden();
            $this->actingAs($seller)->post("/seller/disputes/{$report->id}/contest", ['message' => 'Non.'])->assertForbidden();
            $this->actingAs($seller)->post("/seller/disputes/{$report->id}/replace", ['code' => 'NEW-CODE-1'])->assertForbidden();
            $this->assertSame(KeyReportStatus::OPEN, $report->fresh()->status);
        }
    }

    public function test_an_admin_does_not_answer_a_seller_dispute_through_the_seller_space(): void
    {
        $report = $this->dispute($this->seller());

        $this->actingAs(User::factory()->admin()->create())
            ->post("/seller/disputes/{$report->id}/contest", ['message' => 'Non.'])
            ->assertForbidden();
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
        $this->assertTrue(GamesKeys::codeExists('ABCD 1234 wxyz'));

        $message = $report->messages()->sole();
        $this->assertSame(KeyReportMessage::SELLER, $message->author_role);
        $this->assertSame($seller->id, $message->author_id);
        $this->assertStringNotContainsString('1234', $message->body);
    }

    public function test_a_duplicate_code_is_refused_after_normalisation(): void
    {
        $seller = $this->seller();
        $report = $this->dispute($seller);
        $other = GamesKeys::factory()->create(['code' => 'AAAA-BBBB-CCCC']);

        foreach (['aaaa bbbb cccc', 'AAAABBBBCCCC', 'aaaa_bbbb-cccc'] as $duplicate) {
            $this->actingAs($seller)->post("/seller/disputes/{$report->id}/replace", ['code' => $duplicate])
                ->assertSessionHasErrors(['code' => 'Ce code est déjà présent sur la plateforme : saisis un code inédit.']);
        }

        $report->refresh();
        $this->assertSame(KeyReportStatus::OPEN, $report->status);
        $this->assertSame(0, $report->messages()->count());
        $this->assertNotSame('aaaa bbbb cccc', $report->gameKey->fresh()->code);
        $this->assertSame($other->code_hash, GamesKeys::hashCode('AAAA-BBBB-CCCC'));
    }

    public function test_the_current_code_is_a_duplicate_too(): void
    {
        $seller = $this->seller();
        $report = $this->dispute($seller);

        $this->actingAs($seller)
            ->post("/seller/disputes/{$report->id}/replace", ['code' => strtolower($report->gameKey->code)])
            ->assertSessionHasErrors('code');

        $this->assertSame(KeyReportStatus::OPEN, $report->fresh()->status);
    }

    public function test_the_new_code_is_required_and_needs_useful_characters(): void
    {
        $seller = $this->seller();
        $report = $this->dispute($seller);

        $this->actingAs($seller)->post("/seller/disputes/{$report->id}/replace", ['code' => ''])->assertSessionHasErrors('code');
        $this->actingAs($seller)->post("/seller/disputes/{$report->id}/replace", ['code' => ' - _ '])->assertSessionHasErrors('code');
        $this->actingAs($seller)->post("/seller/disputes/{$report->id}/replace", ['code' => str_repeat('A', 65)])->assertSessionHasErrors('code');

        $this->assertSame(KeyReportStatus::OPEN, $report->fresh()->status);
    }

    public function test_a_resolved_dispute_cannot_be_replaced_again(): void
    {
        $seller = $this->seller();
        $report = $this->dispute($seller, ['status' => KeyReportStatus::REPLACED, 'resolved_at' => now()]);

        $this->actingAs($seller)->post("/seller/disputes/{$report->id}/replace", ['code' => 'NEW-CODE-1'])->assertForbidden();
    }

    // --- Contestation ------------------------------------------------------

    public function test_the_seller_contests_with_a_message_and_the_dispute_goes_to_the_admin(): void
    {
        $seller = $this->seller();
        $report = $this->dispute($seller);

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

    public function test_a_contestation_needs_a_message(): void
    {
        $seller = $this->seller();
        $report = $this->dispute($seller);

        $this->actingAs($seller)->post("/seller/disputes/{$report->id}/contest", ['message' => ''])->assertSessionHasErrors('message');
        $this->actingAs($seller)->post("/seller/disputes/{$report->id}/contest", ['message' => str_repeat('a', 1001)])->assertSessionHasErrors('message');

        $this->assertSame(KeyReportStatus::OPEN, $report->fresh()->status);
    }

    // --- Remboursement Stripe ----------------------------------------------

    public function test_the_seller_refund_calls_stripe_for_the_line_amount_and_stores_the_refund_id(): void
    {
        $seller = $this->seller();
        $report = $this->dispute($seller, [], 12.34);
        $this->expectRefund($this->fakeStripe(), $report, 1234, 're_abc');

        $this->actingAs($seller)->post("/seller/disputes/{$report->id}/refund")
            ->assertSessionHas('success', 'L’acheteur est remboursé par Stripe.');

        $report->refresh();
        $this->assertSame(KeyReportStatus::REFUNDED, $report->status);
        $this->assertSame('re_abc', $report->stripe_refund_id);
        $this->assertNotNull($report->resolved_at);

        $message = $report->messages()->sole();
        $this->assertSame(KeyReportMessage::SELLER, $message->author_role);
        $this->assertStringContainsString('12,34', $message->body);
    }

    public function test_the_service_fee_of_the_line_is_refunded_when_the_column_exists(): void
    {
        config(['services.service_fee.percent' => 8, 'services.service_fee.min' => 0]);

        $seller = $this->seller();
        $report = $this->dispute($seller, [], 15);
        $report->order->update(['service_fee' => 1.20]);
        $this->expectRefund($this->fakeStripe(), $report, 1620);

        $this->actingAs($seller)->post("/seller/disputes/{$report->id}/refund")->assertSessionHas('success');

        $this->assertSame(KeyReportStatus::REFUNDED, $report->fresh()->status);
    }

    public function test_the_refund_is_not_done_twice_on_a_double_click(): void
    {
        $seller = $this->seller();
        $report = $this->dispute($seller);
        // `once()` : un second appel à Stripe ferait échouer le test.
        $this->expectRefund($this->fakeStripe(), $report);

        $this->actingAs($seller)->post("/seller/disputes/{$report->id}/refund")->assertSessionHas('success', 'L’acheteur est remboursé par Stripe.');
        // Le second clic arrive sur un litige déjà traité : l'accès est refusé, sans nouvel appel Stripe.
        $this->actingAs($seller)->post("/seller/disputes/{$report->id}/refund")->assertForbidden();

        $this->assertSame(1, $report->messages()->count());
    }

    public function test_a_second_refund_of_the_same_dispute_is_idempotent_at_the_service_level(): void
    {
        $report = $this->dispute($this->seller());
        $this->expectRefund($this->fakeStripe(), $report);
        $service = app(DisputeService::class);

        $this->assertTrue($service->refund($report, KeyReportMessage::ADMIN, null));
        // Deux requêtes parties avec le même litige « ouvert » en mémoire : la seconde relit sous verrou.
        $this->assertFalse($service->refund($report, KeyReportMessage::ADMIN, null));

        $this->assertSame(1, $report->messages()->count());
    }

    public function test_a_stored_refund_id_closes_the_dispute_without_calling_stripe_again(): void
    {
        $report = $this->dispute($this->seller(), ['stripe_refund_id' => 're_already']);
        $this->fakeStripe()->shouldNotReceive('refund');

        $this->assertFalse(app(DisputeService::class)->refund($report, KeyReportMessage::ADMIN, null));

        $report->refresh();
        $this->assertSame(KeyReportStatus::REFUNDED, $report->status);
        $this->assertSame('re_already', $report->stripe_refund_id);
        $this->assertNotNull($report->resolved_at);
    }

    public function test_without_stripe_the_dispute_is_never_marked_refunded(): void
    {
        config(['services.stripe.secret' => '']);
        $seller = $this->seller();
        $report = $this->dispute($seller);

        $response = $this->actingAs($seller)->post("/seller/disputes/{$report->id}/refund");

        $response->assertSessionHas('error', 'Stripe n’est pas configuré : le remboursement est impossible et le litige reste en cours.');
        $report->refresh();
        $this->assertSame(KeyReportStatus::OPEN, $report->status);
        $this->assertNull($report->stripe_refund_id);
        $this->assertNull($report->resolved_at);
        $this->assertSame(0, $report->messages()->count());
    }

    public function test_without_stripe_the_admin_refund_is_refused_too(): void
    {
        config(['services.stripe.secret' => '']);
        $report = $this->dispute($this->seller(), ['status' => KeyReportStatus::SELLER_REPLIED]);

        $this->actingAs(User::factory()->admin()->create())->post("/admin/disputes/{$report->id}/refund")
            ->assertSessionHas('error');

        $this->assertSame(KeyReportStatus::SELLER_REPLIED, $report->fresh()->status);
        $this->assertNull($report->fresh()->stripe_refund_id);
    }

    public function test_a_stripe_error_leaves_the_dispute_unresolved(): void
    {
        if (! class_exists(InvalidRequestException::class)) {
            $this->markTestSkipped('Le SDK Stripe n’est pas installé dans cet environnement.');
        }

        $seller = $this->seller();
        $report = $this->dispute($seller);
        $this->fakeStripe()->shouldReceive('refund')->once()->andThrow(new InvalidRequestException('Charge already refunded.'));

        $this->actingAs($seller)->post("/seller/disputes/{$report->id}/refund")
            ->assertSessionHas('error', 'Stripe a refusé le remboursement : Charge already refunded.');

        $report->refresh();
        $this->assertSame(KeyReportStatus::OPEN, $report->status);
        $this->assertNull($report->stripe_refund_id);
    }

    public function test_an_order_without_stripe_payment_is_not_refunded(): void
    {
        $seller = $this->seller();
        $report = $this->dispute($seller);
        PaymentCheckout::query()->where('order_id', $report->order_id)->delete();
        $this->fakeStripe()->shouldNotReceive('refund');

        $this->actingAs($seller)->post("/seller/disputes/{$report->id}/refund")->assertSessionHas('error');

        $this->assertSame(KeyReportStatus::OPEN, $report->fresh()->status);
    }

    public function test_refunding_every_line_of_an_order_gives_back_exactly_what_was_paid(): void
    {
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
    }

    public function test_a_service_fee_change_after_payment_does_not_move_the_refund(): void
    {
        config(['services.service_fee.percent' => 8, 'services.service_fee.min' => 0]);

        $report = $this->dispute($this->seller(), [], 15);
        $report->order->update(['service_fee' => 1.20]);

        $service = app(DisputeService::class);
        $this->assertSame(1620, $service->refundCents($report));

        config(['services.service_fee.percent' => 50, 'services.service_fee.min' => 5]);

        $this->assertSame(1620, $service->refundCents($report));
    }

    public function test_the_refund_without_service_fee_is_the_line_price_alone(): void
    {
        $report = $this->dispute($this->seller(), [], 15);

        $this->assertSame(1500, app(DisputeService::class)->refundCents($report));
    }

    public function test_the_card_amounts_are_loaded_in_a_fixed_number_of_queries(): void
    {
        $reports = collect(range(1, 4))->map(fn (): KeyReport => $this->dispute($this->seller()));

        DB::flushQueryLog();
        DB::enableQueryLog();

        $amounts = app(DisputeService::class)->refundCentsFor($reports);

        $this->assertCount(3, DB::getQueryLog());
        $this->assertCount(4, $amounts);
    }

    public function test_a_second_replacement_request_is_refused_after_the_first_one(): void
    {
        $admin = User::factory()->admin()->create();
        $report = $this->dispute($this->seller(), ['status' => KeyReportStatus::SELLER_REPLIED]);

        $this->actingAs($admin)->post("/admin/disputes/{$report->id}/request-replacement")->assertSessionHas('success');

        // Le vendeur conteste de nouveau : l'admin ne peut plus que rembourser ou rejeter.
        $report->refresh()->update(['status' => KeyReportStatus::SELLER_REPLIED]);
        $this->actingAs($admin)->post("/admin/disputes/{$report->id}/request-replacement")->assertSessionHas('error');

        $this->assertSame(KeyReportStatus::SELLER_REPLIED, $report->fresh()->status);
        $this->assertSame(1, $report->messages()->count());
    }

    // --- Échéance ----------------------------------------------------------

    public function test_the_command_is_scheduled_every_hour(): void
    {
        $event = collect(app(Schedule::class)->events())
            ->first(fn (Event $event): bool => str_contains((string) $event->command, 'disputes:expire'));

        $this->assertNotNull($event);
        $this->assertSame('0 * * * *', $event->expression);
        $this->assertTrue($event->withoutOverlapping);
    }

    public function test_unanswered_disputes_are_refunded_once_the_72_hours_are_over(): void
    {
        $report = $this->dispute($this->seller(), ['respond_before' => now()->addHours(72)]);
        $this->expectRefund($this->fakeStripe(), $report, 1500, 're_auto');

        // Avant l'échéance : rien.
        Carbon::setTestNow(now()->addHours(71));
        $this->artisan('disputes:expire')->assertSuccessful();
        $this->assertSame(KeyReportStatus::OPEN, $report->fresh()->status);

        // Après : remboursé, par le système.
        Carbon::setTestNow(now()->addHours(2));
        $this->artisan('disputes:expire')->expectsOutput('1 litige(s) remboursé(s).')->assertSuccessful();

        $report->refresh();
        $this->assertSame(KeyReportStatus::REFUNDED, $report->status);
        $this->assertSame('re_auto', $report->stripe_refund_id);
        $message = $report->messages()->sole();
        $this->assertSame(KeyReportMessage::SYSTEM, $message->author_role);
        $this->assertNull($message->author_id);

        // Une seconde passe ne rembourse pas deux fois (`once()` côté Stripe).
        $this->artisan('disputes:expire')->expectsOutput('0 litige(s) remboursé(s).')->assertSuccessful();
    }

    public function test_a_zero_euro_line_is_closed_by_the_command_instead_of_failing_every_hour(): void
    {
        $this->fakeStripe()->shouldNotReceive('refund');
        $report = $this->dispute($this->seller(), ['respond_before' => now()->subMinute()], 0.0);

        $this->artisan('disputes:expire')->expectsOutput('0 litige(s) remboursé(s).')->assertSuccessful();

        $report->refresh();
        $this->assertSame(KeyReportStatus::REFUNDED, $report->status);
        $this->assertNull($report->stripe_refund_id);
        $this->assertStringContainsString('0 €', $report->messages()->sole()->body);

        // Plus rien à reprendre à la passe suivante.
        $this->artisan('disputes:expire')->assertSuccessful();
    }

    public function test_an_unexpected_error_on_one_dispute_does_not_stop_the_others(): void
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

    public function test_the_command_leaves_contested_and_resolved_disputes_alone(): void
    {
        $this->fakeStripe()->shouldNotReceive('refund');
        $past = ['respond_before' => now()->subDay()];
        $contested = $this->dispute($this->seller(), [...$past, 'status' => KeyReportStatus::SELLER_REPLIED]);
        $replaced = $this->dispute($this->seller(), [...$past, 'status' => KeyReportStatus::REPLACED]);
        $rejected = $this->dispute($this->seller(), [...$past, 'status' => KeyReportStatus::REJECTED]);

        $this->artisan('disputes:expire')->assertSuccessful();

        $this->assertSame(KeyReportStatus::SELLER_REPLIED, $contested->fresh()->status);
        $this->assertSame(KeyReportStatus::REPLACED, $replaced->fresh()->status);
        $this->assertSame(KeyReportStatus::REJECTED, $rejected->fresh()->status);
    }

    public function test_the_command_then_a_click_does_not_refund_twice(): void
    {
        $report = $this->dispute($this->seller(), ['respond_before' => now()->subMinute()]);
        $this->expectRefund($this->fakeStripe(), $report);

        $this->artisan('disputes:expire')->assertSuccessful();

        $admin = User::factory()->admin()->create();
        // Le clic de l'admin sur une page restée ouverte : litige déjà traité.
        $this->actingAs($admin)->post("/admin/disputes/{$report->id}/refund")->assertForbidden();
        $this->assertFalse(app(DisputeService::class)->refund($report, KeyReportMessage::ADMIN, $admin));

        $this->assertSame(1, $report->messages()->count());
    }

    public function test_the_command_fails_loudly_without_stripe_and_keeps_the_dispute_open(): void
    {
        config(['services.stripe.secret' => '']);
        $report = $this->dispute($this->seller(), ['respond_before' => now()->subMinute()]);

        $this->artisan('disputes:expire')->assertFailed();

        $report->refresh();
        $this->assertSame(KeyReportStatus::OPEN, $report->status);
        $this->assertNull($report->stripe_refund_id);
    }

    public function test_a_seller_answer_arriving_before_the_command_wins(): void
    {
        $seller = $this->seller();
        $report = $this->dispute($seller, ['respond_before' => now()->subMinute()]);
        $this->fakeStripe()->shouldNotReceive('refund');

        // L'objet en mémoire du litige est périmé : la relecture sous verrou voit la contestation.
        KeyReport::query()->whereKey($report->id)->update(['status' => KeyReportStatus::SELLER_REPLIED]);

        $this->assertFalse(app(DisputeService::class)->refundIfExpired($report->id));
        $this->assertSame(KeyReportStatus::SELLER_REPLIED, $report->fresh()->status);
    }

    // --- Arbitrage admin ---------------------------------------------------

    public function test_the_admin_list_holds_contested_expired_and_stock_disputes_only(): void
    {
        $contested = $this->dispute($this->seller(), ['status' => KeyReportStatus::SELLER_REPLIED]);
        $expired = $this->dispute($this->seller(), ['respond_before' => now()->subHour()]);
        $stock = $this->dispute(null);
        $this->dispute($this->seller());
        $this->dispute($this->seller(), ['status' => KeyReportStatus::REFUNDED, 'resolved_at' => now()]);

        $this->actingAs(User::factory()->admin()->create())->get('/admin/disputes')
            ->assertOk()
            ->assertInertia(function (Assert $page) use ($contested, $expired, $stock): void {
                $page->component('Admin/Disputes/Index')->where('view', 'a-traiter')->has('disputes.data', 3);
                $ids = collect($page->toArray()['props']['disputes']['data'])->pluck('id')->all();
                $this->assertEqualsCanonicalizing([$contested->id, $expired->id, $stock->id], $ids);
            });
    }

    public function test_the_admin_can_list_the_resolved_disputes(): void
    {
        $this->dispute($this->seller());
        $done = $this->dispute($this->seller(), ['status' => KeyReportStatus::REFUNDED, 'resolved_at' => now(), 'stripe_refund_id' => 're_demo']);

        $this->actingAs(User::factory()->admin()->create())->get('/admin/disputes?vue=traites')
            ->assertInertia(fn (Assert $page) => $page
                ->where('view', 'traites')
                ->has('disputes.data', 1)
                ->where('disputes.data.0.id', $done->id)
                ->where('disputes.data.0.stripe_refund_id', 're_demo')
                ->where('disputes.data.0.can_arbitrate', false));
    }

    public function test_only_admins_reach_the_admin_disputes(): void
    {
        $report = $this->dispute($this->seller(), ['status' => KeyReportStatus::SELLER_REPLIED]);
        $this->fakeStripe()->shouldNotReceive('refund');
        $seller = $report->seller;

        $this->get('/admin/disputes')->assertRedirect('/login');
        $this->actingAs($seller)->get('/admin/disputes')->assertForbidden();
        $this->actingAs($seller)->post("/admin/disputes/{$report->id}/refund")->assertForbidden();
        $this->actingAs($seller)->post("/admin/disputes/{$report->id}/reject", ['reason' => 'x'])->assertForbidden();
        $this->actingAs($report->buyer)->post("/admin/disputes/{$report->id}/refund")->assertForbidden();
    }

    public function test_the_dispute_card_shows_the_seller_pseudo_not_the_account_name(): void
    {
        $seller = User::factory()->seller()->create(['name' => 'Camille Durand']);
        $seller->sellerProfile->update(['pseudo' => 'CamKeys']);
        $this->dispute($seller, ['status' => KeyReportStatus::SELLER_REPLIED]);

        $response = $this->actingAs(User::factory()->admin()->create())->get('/admin/disputes')
            ->assertInertia(fn (Assert $page) => $page->where('disputes.data.0.seller_name', 'CamKeys'));

        $this->assertStringNotContainsString('Durand', $response->getContent());
    }

    public function test_the_seller_never_sees_the_stripe_refund_id(): void
    {
        $seller = $this->seller();
        $this->dispute($seller, ['status' => KeyReportStatus::REFUNDED, 'resolved_at' => now(), 'stripe_refund_id' => 're_secret']);

        $response = $this->actingAs($seller)->get('/seller/disputes')->assertOk();

        $this->assertStringNotContainsString('re_secret', $response->getContent());
    }

    public function test_the_admin_refunds_a_contested_dispute(): void
    {
        $admin = User::factory()->admin()->create();
        $report = $this->dispute($this->seller(), ['status' => KeyReportStatus::SELLER_REPLIED]);
        $this->expectRefund($this->fakeStripe(), $report, 1500, 're_admin');

        $this->actingAs($admin)->post("/admin/disputes/{$report->id}/refund")->assertSessionHas('success');

        $report->refresh();
        $this->assertSame(KeyReportStatus::REFUNDED, $report->status);
        $this->assertSame('re_admin', $report->stripe_refund_id);
        $this->assertSame(KeyReportMessage::ADMIN, $report->messages()->sole()->author_role);
    }

    public function test_the_admin_refunds_a_ggdeals_stock_dispute(): void
    {
        $report = $this->dispute(null);
        $this->expectRefund($this->fakeStripe(), $report);

        $this->actingAs(User::factory()->admin()->create())->post("/admin/disputes/{$report->id}/refund")->assertSessionHas('success');

        $this->assertSame(KeyReportStatus::REFUNDED, $report->fresh()->status);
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
        $this->assertSame('Signalement rejeté : La clé est valide sur Steam.', $report->messages()->sole()->body);

        $this->actingAs($report->buyer)->get("/profile/reports/{$report->id}")
            ->assertInertia(fn (Assert $page) => $page->where('report.history.1.body', 'Signalement rejeté : La clé est valide sur Steam.'));
        $this->actingAs($report->seller)->get('/seller/disputes')
            ->assertInertia(fn (Assert $page) => $page->where('disputes.data.0.history.1.body', 'Signalement rejeté : La clé est valide sur Steam.'));
    }

    public function test_the_admin_asks_the_seller_for_a_replacement_and_gives_him_72_hours(): void
    {
        $admin = User::factory()->admin()->create();
        $report = $this->dispute($this->seller(), ['status' => KeyReportStatus::SELLER_REPLIED, 'respond_before' => now()->subHour()]);

        $this->actingAs($admin)->post("/admin/disputes/{$report->id}/request-replacement", ['note' => 'Envoie un code valide.'])
            ->assertSessionHas('success');

        $report->refresh();
        $this->assertSame(KeyReportStatus::OPEN, $report->status);
        $this->assertTrue($report->respond_before->equalTo(now()->addHours(72)));
        $this->assertStringContainsString('Envoie un code valide.', $report->messages()->sole()->body);

        // Le vendeur peut de nouveau répondre, et le litige a quitté la liste d'arbitrage.
        $this->actingAs($report->seller)->get('/seller/disputes')->assertInertia(fn (Assert $page) => $page->where('disputes.data.0.can_respond', true));
        $this->actingAs($admin)->get('/admin/disputes')->assertInertia(fn (Assert $page) => $page->has('disputes.data', 0));
    }

    public function test_a_replacement_cannot_be_requested_from_the_ggdeals_stock(): void
    {
        $report = $this->dispute(null);

        $this->actingAs(User::factory()->admin()->create())
            ->post("/admin/disputes/{$report->id}/request-replacement")
            ->assertSessionHas('error');

        $this->assertSame(0, $report->messages()->count());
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
        $this->assertSame(KeyReportMessage::ADMIN, $stock->messages()->sole()->author_role);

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

    // --- Historique --------------------------------------------------------

    public function test_every_action_adds_a_dated_message_the_buyer_and_the_seller_both_read(): void
    {
        $seller = $this->seller();
        $report = $this->dispute($seller);

        $this->actingAs($seller)->post("/seller/disputes/{$report->id}/contest", ['message' => 'Elle marche.']);
        Carbon::setTestNow(now()->addHour());
        $this->actingAs(User::factory()->admin()->create())->post("/admin/disputes/{$report->id}/reject", ['reason' => 'Vérifiée.']);

        $buyerView = $this->actingAs($report->buyer)->get("/profile/reports/{$report->id}");
        $sellerView = $this->actingAs($seller)->get('/seller/disputes');

        $buyerView->assertInertia(fn (Assert $page) => $page
            ->where('report.history.0.author', 'Toi')
            ->where('report.history.1.author', 'Le vendeur')
            ->where('report.history.1.created_at', '2026-11-28T12:00:00+00:00')
            ->where('report.history.2.author', 'ggdeals')
            ->where('report.history.2.created_at', '2026-11-28T13:00:00+00:00'));
        $sellerView->assertInertia(fn (Assert $page) => $page
            ->where('disputes.data.0.history.0.author', 'L’acheteur')
            ->where('disputes.data.0.history.1.author', 'Toi')
            ->where('disputes.data.0.history.2.author', 'ggdeals')
            ->has('disputes.data.0.history', 3));
    }

    // --- Statistiques ------------------------------------------------------

    public function test_a_refunded_key_leaves_the_seller_sales_and_revenue(): void
    {
        $seller = $this->seller();
        $kept = $this->dispute($seller, ['status' => KeyReportStatus::REPLACED, 'resolved_at' => now()]);
        $open = $this->dispute($seller);
        $refunded = $this->dispute($seller);

        $statistics = app(SalesStatistics::class);
        $before = $statistics->forSeller($seller, 30);
        $this->assertSame(45.0, $before['summary']['revenue']);
        $this->assertSame(3, $before['summary']['keys_sold']);
        $this->assertSame(3, GamesKeys::query()->countedAsSales()->where('user_id', $seller->id)->count());

        $this->expectRefund($this->fakeStripe(), $refunded);
        $this->actingAs($seller)->post("/seller/disputes/{$refunded->id}/refund")->assertSessionHas('success');

        $after = $statistics->forSeller($seller, 30);
        $this->assertSame(30.0, $after['summary']['revenue']);
        $this->assertSame(2, $after['summary']['keys_sold']);
        $this->assertSame(2, GamesKeys::query()->countedAsSales()->where('user_id', $seller->id)->count());
        $this->assertSame(30.0, array_sum(array_column($after['revenue_series'], 'revenue')));
        $this->assertSame(2, array_sum(array_column($after['top_games'], 'units_sold')));

        // Remplacée ou ouverte : la vente compte toujours.
        $this->assertSame(1, GamesKeys::query()->countedAsSales()->whereKey($kept->game_key_id)->count());
        $this->assertSame(1, GamesKeys::query()->countedAsSales()->whereKey($open->game_key_id)->count());
    }

    public function test_a_refunded_key_leaves_the_seller_stats_page_and_the_admin_totals(): void
    {
        $seller = $this->seller();
        $this->dispute($seller);
        $this->dispute(null);
        $refunded = $this->dispute($seller);
        $refundedStock = $this->dispute(null);

        foreach ([$refunded, $refundedStock] as $report) {
            $report->update(['status' => KeyReportStatus::REFUNDED, 'resolved_at' => now(), 'stripe_refund_id' => 're_'.$report->id]);
        }

        $this->actingAs($seller)->get('/seller/stats')
            ->assertInertia(fn (Assert $page) => $page
                ->where('summary.revenue', 15)
                ->where('summary.keys_sold', 1)
                ->where('has_sales', true));

        $admin = $statistics = app(SalesStatistics::class)->forAdmin(30);
        $this->assertSame(30.0, $admin['summary']['sales_volume']);
        $this->assertSame(2, $admin['summary']['keys_sold']);
        $this->assertSame(15.0, $admin['top_sellers'][0]['revenue']);
    }

    public function test_the_sales_count_of_the_game_page_leaves_refunded_keys_out(): void
    {
        $seller = $this->seller();
        $this->dispute($seller);
        $refunded = $this->dispute($seller);
        $refunded->update(['status' => KeyReportStatus::REFUNDED, 'resolved_at' => now()]);

        $count = app(SellerReputation::class)->forSellers([$seller->id])[$seller->id]['sales_count'];

        $this->assertSame(1, $count);
    }

    public function test_the_order_stays_paid_after_a_refund(): void
    {
        $report = $this->dispute($this->seller());
        $this->expectRefund($this->fakeStripe(), $report);

        $this->actingAs($report->seller)->post("/seller/disputes/{$report->id}/refund");

        $this->assertTrue(Order::query()->findOrFail($report->order_id)->isPaid());
    }

    // --- Signaler la clé de remplacement ------------------------------------

    public function test_the_buyer_can_report_the_replacement_key_once(): void
    {
        $seller = $this->seller();
        $report = $this->dispute($seller);
        $order = $report->order;
        $key = $report->gameKey;

        $this->actingAs($seller)->post("/seller/disputes/{$report->id}/replace", ['code' => 'REPL-ACE-0001'])->assertSessionHasNoErrors();

        $form = "/profile/orders/{$order->id}/keys/{$key->id}/report";
        $this->actingAs($report->buyer)->get($form)->assertOk();
        $this->actingAs($report->buyer)->post($form, ['reason' => 'invalid', 'description' => 'Le nouveau code est invalide aussi.'])
            ->assertSessionHasNoErrors();

        $this->assertSame(2, KeyReport::query()->where('game_key_id', $key->id)->count());
        $this->assertNotSame(
            $report->fresh()->key_code_hash,
            KeyReport::query()->where('game_key_id', $key->id)->latest('id')->first()->key_code_hash,
        );

        // Le nouveau code ne se signale qu'une fois lui aussi.
        $this->actingAs($report->buyer)->post($form, ['reason' => 'invalid', 'description' => 'Encore.'])
            ->assertSessionHasErrors('report');
        $this->assertSame(2, KeyReport::query()->where('game_key_id', $key->id)->count());
    }

    public function test_the_order_offers_a_new_report_after_a_replacement_and_keeps_the_old_one_listed(): void
    {
        $seller = $this->seller();
        $report = $this->dispute($seller);

        $this->actingAs($report->buyer)->get("/profile/orders/{$report->order_id}")
            ->assertInertia(fn (Assert $page) => $page->where('order.lines.0.can_report', false)->where('order.lines.0.report.id', $report->id));

        $this->actingAs($seller)->post("/seller/disputes/{$report->id}/replace", ['code' => 'REPL-ACE-0002']);

        $this->actingAs($report->buyer)->get("/profile/orders/{$report->order_id}")
            ->assertInertia(fn (Assert $page) => $page
                ->where('order.lines.0.can_report', true)
                ->where('order.lines.0.report.status', 'replaced')
                ->where('order.lines.0.code', 'REPL-ACE-0002'));
    }

    public function test_the_code_of_a_refunded_key_is_no_longer_shown_on_the_order(): void
    {
        $report = $this->dispute($this->seller());
        $this->expectRefund($this->fakeStripe(), $report);

        $this->actingAs($report->seller)->post("/seller/disputes/{$report->id}/refund");

        $response = $this->actingAs($report->buyer)->get("/profile/orders/{$report->order_id}")
            ->assertInertia(fn (Assert $page) => $page->where('order.lines.0.code', null)->where('order.lines.0.can_report', false));
        $this->assertStringNotContainsString($report->gameKey->code, $response->getContent());
    }

    public function test_a_refunded_key_that_was_replaced_before_still_leaves_the_sales(): void
    {
        $seller = $this->seller();
        $report = $this->dispute($seller, ['status' => KeyReportStatus::REPLACED, 'resolved_at' => now()]);
        $second = KeyReport::factory()->create([
            'order_id' => $report->order_id,
            'game_key_id' => $report->game_key_id,
            'key_code_hash' => 'new-hash',
            'buyer_id' => $report->buyer_id,
            'seller_id' => $seller->id,
            'status' => KeyReportStatus::REFUNDED,
            'resolved_at' => now(),
        ]);

        $this->assertSame(0, GamesKeys::query()->countedAsSales()->whereKey($report->game_key_id)->count());
        $this->assertSame('new-hash', $second->key_code_hash);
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

        // La page de suivi reste celle de l'acheteur ; le vendeur et l'admin passent par leurs listes.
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
