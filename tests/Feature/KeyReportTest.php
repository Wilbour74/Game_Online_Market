<?php

namespace Tests\Feature;

use App\Enums\GameKeyStatus;
use App\Enums\KeyReportReason;
use App\Enums\KeyReportStatus;
use App\Models\GamesKeys;
use App\Models\KeyReport;
use App\Models\KeyReportMessage;
use App\Models\Order;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\ExpectationFailedException;
use Tests\Support\BuildsSales;
use Tests\TestCase;

class KeyReportTest extends TestCase
{
    use BuildsSales, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Carbon::setTestNow('2026-11-28 12:00:00');
        Storage::fake(KeyReport::DISK);
        Storage::fake('public');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /**
     * Commande payée il y a $daysAgo jours, avec une clé vendue par $seller
     * (null : stock ggdeals). Renvoie la commande et sa clé.
     *
     * @return array{0: Order, 1: GamesKeys, 2: User}
     */
    private function paidOrderWithKey(?User $seller = null, float $daysAgo = 2, ?User $buyer = null): array
    {
        $buyer ??= User::factory()->create();
        $key = GamesKeys::factory()->sold()->create(['user_id' => $seller?->id]);
        $order = $this->paidOrder([[$key, 10.0]], now()->subDays($daysAgo), $buyer);

        return [$order, $key, $buyer];
    }

    /**
     * Vraie petite image : GD n'est pas garanti partout, et la validation lit
     * le contenu du fichier, pas son nom.
     */
    private function image(string $name, ?int $reportedKb = null): UploadedFile
    {
        $bytes = match (strtolower(pathinfo($name, PATHINFO_EXTENSION))) {
            'webp' => base64_decode('UklGRhoAAABXRUJQVlA4TA0AAAAvAAAAEAcQERGIiP4HAA=='),
            'jpg', 'jpeg' => base64_decode('/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////wgALCAABAAEBAREA/8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPxA='),
            default => base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='),
        };
        $file = UploadedFile::fake()->createWithContent($name, $bytes);

        return $reportedKb === null ? $file : $file->size($reportedKb);
    }

    private function formUrl(Order $order, GamesKeys $key): string
    {
        return "/profile/orders/{$order->id}/keys/{$key->id}/report";
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function report(User $user, Order $order, GamesKeys $key, array $data = []): TestResponse
    {
        return $this->actingAs($user)->post($this->formUrl($order, $key), array_merge([
            'reason' => 'invalid',
            'description' => 'Steam répond que la clé est invalide.',
        ], $data));
    }

    // --- Signaler ----------------------------------------------------------

    public function test_the_buyer_reports_a_key_and_it_stays_sold(): void
    {
        $seller = User::factory()->seller()->create();
        [$order, $key, $buyer] = $this->paidOrderWithKey($seller);

        $this->actingAs($buyer)->get($this->formUrl($order, $key))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Profile/Reports/Create')->has('reasons', 5))
            ->assertDontSee($key->code);

        $response = $this->report($buyer, $order, $key, [
            'reason' => 'wrong_launcher_or_region',
            'description' => 'La clé est refusée par mon launcher.',
        ]);

        $report = KeyReport::query()->sole();
        $response->assertRedirect("/profile/reports/{$report->id}")->assertSessionHas('success');

        $this->assertSame($order->id, $report->order_id);
        $this->assertSame($key->id, $report->game_key_id);
        $this->assertSame($buyer->id, $report->buyer_id);
        $this->assertSame($seller->id, $report->seller_id);
        $this->assertSame(KeyReportReason::WRONG_LAUNCHER_OR_REGION, $report->reason);
        $this->assertSame(KeyReportStatus::OPEN, $report->status);
        $this->assertTrue($report->respond_before->equalTo(now()->addHours(72)));
        $this->assertSame(GameKeyStatus::SOLD, $key->fresh()->status);

        // Stock ggdeals : pas de vendeur.
        [$stockOrder, $stockKey, $stockBuyer] = $this->paidOrderWithKey(null);
        $this->report($stockBuyer, $stockOrder, $stockKey)->assertSessionHasNoErrors();
        $this->assertNull(KeyReport::query()->where('game_key_id', $stockKey->id)->sole()->seller_id);
    }

    // --- Droits ------------------------------------------------------------

    public function test_only_the_buyer_of_a_paid_order_can_report(): void
    {
        $seller = User::factory()->seller()->create();
        [$order, $key] = $this->paidOrderWithKey($seller);

        foreach ([User::factory()->create(), $seller, User::factory()->admin()->create()] as $stranger) {
            $this->actingAs($stranger)->get($this->formUrl($order, $key))->assertForbidden();
            $this->report($stranger, $order, $key)->assertForbidden();
        }

        auth()->logout();
        $this->get($this->formUrl($order, $key))->assertRedirect('/login');
        $this->post($this->formUrl($order, $key), ['reason' => 'invalid', 'description' => 'x'])->assertRedirect('/login');

        [$ownOrder, , $buyer] = $this->paidOrderWithKey();
        $foreign = GamesKeys::factory()->sold()->create();
        $this->report($buyer, $ownOrder, $foreign)->assertNotFound();

        $pendingKey = GamesKeys::factory()->reserved()->create();
        $pending = $this->pendingOrder([[$pendingKey, 10.0]], $buyer);
        $this->report($buyer, $pending, $pendingKey)->assertSessionHasErrors('report');

        $this->assertSame(0, KeyReport::query()->count());
    }

    // --- Délai de garantie -------------------------------------------------

    public function test_a_report_is_accepted_until_the_end_of_the_guarantee_then_refused(): void
    {
        $this->assertSame(14, config('ggdeals.guarantee_days'));

        // Payée il y a exactement 14 jours : le dernier instant du délai.
        [$order, $key, $buyer] = $this->paidOrderWithKey(daysAgo: 14);
        [$lateOrder, $lateKey] = $this->paidOrderWithKey(daysAgo: 14, buyer: $buyer);

        $this->report($buyer, $order, $key)->assertSessionHasNoErrors();

        Carbon::setTestNow(now()->addSecond());
        $this->report($buyer, $lateOrder, $lateKey, ['screenshot' => $this->image('a.png')])
            ->assertSessionHasErrors('report');
        $this->actingAs($buyer)->get($this->formUrl($lateOrder, $lateKey))
            ->assertRedirect("/profile/orders/{$lateOrder->id}")
            ->assertSessionHas('error');

        $this->assertSame(1, KeyReport::query()->count());
        $this->assertSame([], Storage::disk(KeyReport::DISK)->allFiles());

        // Le délai suit la configuration.
        config(['ggdeals.guarantee_days' => 30]);
        $this->report($buyer, $lateOrder, $lateKey)->assertSessionHasNoErrors();
    }

    public function test_a_replaced_key_can_be_reported_for_72_hours_after_the_replacement_even_past_the_guarantee(): void
    {
        [$order, $key, $buyer] = $this->paidOrderWithKey(daysAgo: 20);
        KeyReport::factory()->create([
            'order_id' => $order->id,
            'game_key_id' => $key->id,
            'buyer_id' => $buyer->id,
            'key_code_hash' => 'old-hash',
            'status' => KeyReportStatus::REPLACED,
            'resolved_at' => now()->subHours(71),
        ]);

        $this->report($buyer, $order, $key)->assertSessionHasNoErrors();

        [$lateOrder, $lateKey] = $this->paidOrderWithKey(daysAgo: 20, buyer: $buyer);
        KeyReport::factory()->create([
            'order_id' => $lateOrder->id,
            'game_key_id' => $lateKey->id,
            'buyer_id' => $buyer->id,
            'key_code_hash' => 'old-hash',
            'status' => KeyReportStatus::REPLACED,
            'resolved_at' => now()->subHours(73),
        ]);

        $this->report($buyer, $lateOrder, $lateKey)->assertSessionHasErrors('report');
    }

    // --- Une fois par clé --------------------------------------------------

    public function test_a_key_can_only_be_reported_once(): void
    {
        [$order, $key, $buyer] = $this->paidOrderWithKey();

        $this->report($buyer, $order, $key)->assertSessionHasNoErrors();
        $report = KeyReport::query()->sole();
        $this->report($buyer, $order, $key, ['description' => 'Deuxième tentative.'])
            ->assertSessionHasErrors(['report' => 'Cette clé a déjà été signalée.']);
        $this->actingAs($buyer)->get($this->formUrl($order, $key))->assertRedirect("/profile/reports/{$report->id}");

        // Même une fois résolu, le signalement n'est pas rouvert.
        $report->update(['status' => KeyReportStatus::REJECTED, 'resolved_at' => now()]);
        $this->report($buyer, $order, $key)->assertSessionHasErrors('report');
        $this->assertSame(1, KeyReport::query()->count());

        // La base refuse aussi le doublon.
        $this->expectException(QueryException::class);
        KeyReport::factory()->create(['order_id' => $order->id, 'game_key_id' => $key->id, 'buyer_id' => $buyer->id]);
    }

    // --- Validation --------------------------------------------------------

    public function test_the_reason_and_the_description_are_validated(): void
    {
        [$order, $key, $buyer] = $this->paidOrderWithKey();

        $this->report($buyer, $order, $key, ['reason' => 'other'])->assertSessionHasErrors('reason');
        $this->report($buyer, $order, $key, ['description' => ''])->assertSessionHasErrors('description');
        $this->report($buyer, $order, $key, ['description' => str_repeat('a', 1001)])->assertSessionHasErrors('description');
        $this->assertSame(0, KeyReport::query()->count());

        $this->report($buyer, $order, $key, ['description' => str_repeat('é', 1000)])->assertSessionHasNoErrors();
        $this->assertNull(KeyReport::query()->sole()->screenshot_path);
    }

    // --- Capture -----------------------------------------------------------

    public function test_the_screenshot_is_stored_on_the_private_disk_and_validated(): void
    {
        [$order, $key, $buyer] = $this->paidOrderWithKey();

        $disguised = tempnam(sys_get_temp_dir(), 'capture');
        file_put_contents($disguised, 'pas une image');
        $refused = [
            'too big' => $this->image('a.jpg', 2049),
            'svg' => UploadedFile::fake()->createWithContent('capture.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'),
            'text renamed png' => new UploadedFile($disguised, 'capture.png', 'image/png', null, true),
        ];

        foreach ($refused as $label => $file) {
            try {
                $this->report($buyer, $order, $key, ['screenshot' => $file])->assertSessionHasErrors('screenshot');
            } catch (ExpectationFailedException) {
                $this->fail("{$label} doit être refusé");
            }
        }

        @unlink($disguised);
        $this->assertSame(0, KeyReport::query()->count());
        $this->assertSame([], Storage::disk(KeyReport::DISK)->allFiles());

        $this->report($buyer, $order, $key, ['screenshot' => $this->image('erreur.png')])->assertSessionHasNoErrors();

        $path = KeyReport::query()->sole()->screenshot_path;
        // Nom généré : celui du fichier envoyé n'est jamais repris.
        $this->assertStringNotContainsString('erreur', $path);
        Storage::disk(KeyReport::DISK)->assertExists($path);
        Storage::disk('public')->assertMissing($path);
        $this->assertSame('private', config('filesystems.disks.key_reports.visibility'));
    }

    public function test_the_screenshot_is_served_to_the_buyer_the_concerned_seller_and_an_admin_only(): void
    {
        $seller = User::factory()->seller()->create();
        [$order, $key, $buyer] = $this->paidOrderWithKey($seller);
        $this->report($buyer, $order, $key, ['screenshot' => $this->image('a.png')]);
        $report = KeyReport::query()->sole();
        $url = "/reports/{$report->id}/screenshot";

        foreach ([$buyer, $seller, User::factory()->admin()->create()] as $allowed) {
            $response = $this->actingAs($allowed)->get($url)->assertOk();
            $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
            $this->assertStringContainsString('private', $response->headers->get('Cache-Control'));
        }

        $this->actingAs(User::factory()->create())->get($url)->assertForbidden();
        $this->actingAs(User::factory()->seller()->create())->get($url)->assertForbidden();

        // Stock ggdeals : l'acheteur et les admins seulement.
        [$stockOrder, $stockKey, $stockBuyer] = $this->paidOrderWithKey(null);
        $this->report($stockBuyer, $stockOrder, $stockKey, ['screenshot' => $this->image('a.png')]);
        $stockUrl = '/reports/'.KeyReport::query()->where('game_key_id', $stockKey->id)->sole()->id.'/screenshot';
        $this->actingAs($stockBuyer)->get($stockUrl)->assertOk();
        $this->actingAs($seller)->get($stockUrl)->assertForbidden();

        // Fichier absent : introuvable.
        $report->update(['screenshot_path' => 'absent.png']);
        $this->actingAs($buyer)->get($url)->assertNotFound();

        auth()->logout();
        $this->get($url)->assertRedirect('/login');
    }

    // --- Suivi -------------------------------------------------------------

    public function test_the_follow_up_is_for_the_buyer_only_and_never_exposes_the_code(): void
    {
        $seller = User::factory()->seller()->create();
        [$order, $key, $buyer] = $this->paidOrderWithKey($seller);
        $this->report($buyer, $order, $key, ['description' => 'Clé refusée.', 'screenshot' => $this->image('a.png')]);
        $report = KeyReport::query()->sole();
        KeyReportMessage::query()->create([
            'key_report_id' => $report->id, 'author_id' => $seller->id, 'author_role' => 'seller', 'body' => 'Je regarde.',
        ]);

        $response = $this->actingAs($buyer)->get("/profile/reports/{$report->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Profile/Reports/Show')
                ->where('report.status', 'open')
                ->where('report.seller_name', $seller->sellerPublicName())
                ->has('report.history', 2)
                ->where('report.history.1.body', 'Je regarde.'));

        $this->assertNoKeyCodeIn($response, $key);
        $this->assertStringNotContainsString($report->screenshot_path, $response->getContent());

        $this->actingAs($seller)->get("/profile/reports/{$report->id}")->assertForbidden();
        $this->actingAs(User::factory()->create())->get("/profile/reports/{$report->id}")->assertForbidden();
    }

    public function test_my_reports_lists_only_my_own_most_recent_first(): void
    {
        [$order, $key, $buyer] = $this->paidOrderWithKey();
        [$otherOrder, $otherKey] = $this->paidOrderWithKey();
        $older = KeyReport::factory()->create([
            'order_id' => $order->id, 'game_key_id' => $key->id, 'buyer_id' => $buyer->id,
            'created_at' => now()->subDay(),
        ]);
        [$secondOrder, $secondKey] = $this->paidOrderWithKey(buyer: $buyer);
        $newer = KeyReport::factory()->withStatus(KeyReportStatus::REJECTED)->create([
            'order_id' => $secondOrder->id, 'game_key_id' => $secondKey->id, 'buyer_id' => $buyer->id,
        ]);
        KeyReport::factory()->create(['order_id' => $otherOrder->id, 'game_key_id' => $otherKey->id]);

        $this->get('/profile/reports')->assertRedirect('/login');
        $this->actingAs($buyer)->get('/profile/reports')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Profile/Reports/Index')
                ->has('reports.data', 2)
                ->where('reports.data.0.id', $newer->id)
                ->where('reports.data.1.id', $older->id));
    }

    // --- Depuis la commande -----------------------------------------------

    public function test_the_order_offers_a_report_button_only_while_the_guarantee_runs(): void
    {
        $buyer = User::factory()->create();
        $first = GamesKeys::factory()->sold()->create();
        $second = GamesKeys::factory()->sold()->create();
        $order = $this->paidOrder([[$first, 10.0], [$second, 12.0]], now()->subDays(3), $buyer);

        $lines = fn (): array => $this->props($this->actingAs($buyer)->get("/profile/orders/{$order->id}")->assertOk())['order']['lines'];

        $this->assertSame([true, true], array_column($lines(), 'can_report'));

        $this->report($buyer, $order, $first)->assertSessionHasNoErrors();
        $this->assertSame([false, true], array_column($lines(), 'can_report'));

        $guarantee = $this->props($this->actingAs($buyer)->get("/profile/orders/{$order->id}"))['order']['guarantee'];
        $this->assertTrue($guarantee['active']);
        $this->assertTrue(Carbon::parse($guarantee['ends_at'])->equalTo(now()->addDays(11)));

        [$old] = $this->paidOrderWithKey(daysAgo: 15, buyer: $buyer);
        $oldProps = $this->props($this->actingAs($buyer)->get("/profile/orders/{$old->id}")->assertOk())['order'];
        $this->assertFalse($oldProps['lines'][0]['can_report']);
        $this->assertFalse($oldProps['guarantee']['active']);
    }

    // --- Page Garantie -----------------------------------------------------

    public function test_the_guarantee_page_is_public_and_follows_the_configured_delay(): void
    {
        $this->get('/garantie')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Warranty/Show')
                ->where('guarantee_days', 14)
                ->where('respond_within_hours', 72));

        config(['ggdeals.guarantee_days' => 21]);
        $this->get('/garantie')->assertInertia(fn (Assert $page) => $page->where('guarantee_days', 21));
    }

    // --- Définition du « signalement ouvert » -----------------------------

    public function test_unresolved_means_open_or_answered_by_the_seller(): void
    {
        $expected = [];

        foreach (KeyReportStatus::cases() as $status) {
            $report = KeyReport::factory()->withStatus($status)->create();

            if (in_array($status, [KeyReportStatus::OPEN, KeyReportStatus::SELLER_REPLIED], true)) {
                $expected[] = $report->id;
            }
        }

        $this->assertEqualsCanonicalizing($expected, KeyReport::query()->unresolved()->pluck('id')->all());
    }
}
