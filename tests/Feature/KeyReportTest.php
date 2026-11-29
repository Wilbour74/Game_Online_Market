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

    public function test_the_buyer_reports_a_seller_key_and_the_key_stays_sold(): void
    {
        $seller = User::factory()->seller()->create();
        [$order, $key, $buyer] = $this->paidOrderWithKey($seller);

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
        $this->assertSame('La clé est refusée par mon launcher.', $report->description);
        $this->assertSame(KeyReportStatus::OPEN, $report->status);
        $this->assertNull($report->screenshot_path);
        $this->assertTrue($report->respond_before->equalTo(now()->addHours(72)));
        $this->assertSame(GameKeyStatus::SOLD, $key->fresh()->status);
    }

    public function test_a_ggdeals_stock_key_has_no_seller(): void
    {
        [$order, $key, $buyer] = $this->paidOrderWithKey(null);

        $this->report($buyer, $order, $key)->assertSessionHasNoErrors();

        $this->assertNull(KeyReport::query()->sole()->seller_id);
    }

    public function test_the_form_page_is_shown_to_the_buyer_with_the_closed_reason_list(): void
    {
        [$order, $key, $buyer] = $this->paidOrderWithKey();

        $this->actingAs($buyer)->get($this->formUrl($order, $key))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Profile/Reports/Create')
                ->where('line.launcher', 'steam')
                ->where('line.launcher_label', 'Steam')
                ->where('limits.description_max', 1000)
                ->where('limits.screenshot_max_mb', 2)
                ->has('reasons', 5)
                ->where('reasons.0', ['value' => 'already_used', 'label' => 'Clé déjà utilisée'])
                ->where('store_url', url($this->formUrl($order, $key))));
    }

    public function test_the_form_page_never_exposes_the_key_code(): void
    {
        [$order, $key, $buyer] = $this->paidOrderWithKey();

        $this->assertNoKeyCodeIn($this->actingAs($buyer)->get($this->formUrl($order, $key))->assertOk(), $key);
    }

    // --- Droits ------------------------------------------------------------

    public function test_only_the_buyer_of_the_order_can_report(): void
    {
        $seller = User::factory()->seller()->create();
        [$order, $key] = $this->paidOrderWithKey($seller);

        $strangers = [
            'another buyer' => User::factory()->create(),
            'the seller of the key' => $seller,
            'an admin' => User::factory()->admin()->create(),
        ];

        foreach ($strangers as $label => $stranger) {
            $this->actingAs($stranger)->get($this->formUrl($order, $key))->assertForbidden();
            $this->report($stranger, $order, $key)->assertForbidden();
        }

        $this->assertSame(0, KeyReport::query()->count());
    }

    public function test_a_guest_is_sent_to_the_login(): void
    {
        [$order, $key] = $this->paidOrderWithKey();

        $this->get($this->formUrl($order, $key))->assertRedirect('/login');
        $this->post($this->formUrl($order, $key), ['reason' => 'invalid', 'description' => 'x'])->assertRedirect('/login');
    }

    public function test_a_key_that_is_not_in_the_order_is_not_found(): void
    {
        [$order, , $buyer] = $this->paidOrderWithKey();
        $foreign = GamesKeys::factory()->sold()->create();

        $this->actingAs($buyer)->get($this->formUrl($order, $foreign))->assertNotFound();
        $this->report($buyer, $order, $foreign)->assertNotFound();
        $this->assertSame(0, KeyReport::query()->count());
    }

    public function test_an_unpaid_order_cannot_be_reported(): void
    {
        $buyer = User::factory()->create();
        $key = GamesKeys::factory()->reserved()->create();
        $order = $this->pendingOrder([[$key, 10.0]], $buyer);

        $this->report($buyer, $order, $key)->assertSessionHasErrors('report');
        $this->actingAs($buyer)->get($this->formUrl($order, $key))
            ->assertRedirect("/profile/orders/{$order->id}")
            ->assertSessionHas('error');
        $this->assertSame(0, KeyReport::query()->count());
    }

    // --- Délai de garantie -------------------------------------------------

    public function test_the_guarantee_delay_comes_from_the_configuration_and_defaults_to_14_days(): void
    {
        $this->assertSame(14, config('ggdeals.guarantee_days'));
    }

    public function test_a_report_is_accepted_up_to_the_end_of_the_guarantee_delay(): void
    {
        // Payée il y a exactement 14 jours : le dernier instant du délai.
        [$order, $key, $buyer] = $this->paidOrderWithKey(daysAgo: 14);

        $this->report($buyer, $order, $key)->assertSessionHasNoErrors();

        $this->assertSame(1, KeyReport::query()->count());
    }

    public function test_a_report_is_refused_after_the_guarantee_delay_with_a_clear_message(): void
    {
        [$order, $key, $buyer] = $this->paidOrderWithKey(daysAgo: 14);
        Carbon::setTestNow(now()->addSecond());

        $this->report($buyer, $order, $key)
            ->assertSessionHasErrors(['report' => 'Le délai de garantie de 14 jours est dépassé depuis le 28 novembre 2026 : cette clé ne peut plus être signalée.']);

        $this->actingAs($buyer)->get($this->formUrl($order, $key))
            ->assertRedirect("/profile/orders/{$order->id}")
            ->assertSessionHas('error', 'Le délai de garantie de 14 jours est dépassé : cette clé ne peut plus être signalée.');

        $this->assertSame(0, KeyReport::query()->count());
    }

    public function test_the_delay_follows_the_configured_number_of_days(): void
    {
        config(['ggdeals.guarantee_days' => 3]);
        [$recent, $recentKey, $buyer] = $this->paidOrderWithKey(daysAgo: 2);
        [$old, $oldKey] = $this->paidOrderWithKey(daysAgo: 4, buyer: $buyer);

        $this->report($buyer, $recent, $recentKey)->assertSessionHasNoErrors();
        $this->report($buyer, $old, $oldKey)->assertSessionHasErrors('report');
    }

    // --- Une fois par clé --------------------------------------------------

    public function test_a_key_can_only_be_reported_once(): void
    {
        [$order, $key, $buyer] = $this->paidOrderWithKey();

        $this->report($buyer, $order, $key)->assertSessionHasNoErrors();
        $this->report($buyer, $order, $key, ['description' => 'Deuxième tentative.'])
            ->assertSessionHasErrors(['report' => 'Cette clé a déjà été signalée.']);

        $this->assertSame(1, KeyReport::query()->count());
        $this->assertNotSame('Deuxième tentative.', KeyReport::query()->sole()->description);

        // Même une fois résolu, le signalement n'est pas rouvert : la clé n'est plus signalable.
        KeyReport::query()->update(['status' => KeyReportStatus::REJECTED, 'resolved_at' => now()]);
        $this->report($buyer, $order, $key)->assertSessionHasErrors('report');
        $this->assertSame(1, KeyReport::query()->count());
    }

    public function test_the_form_of_an_already_reported_key_sends_to_its_follow_up(): void
    {
        [$order, $key, $buyer] = $this->paidOrderWithKey();
        $report = KeyReport::factory()->create([
            'order_id' => $order->id, 'game_key_id' => $key->id, 'buyer_id' => $buyer->id,
        ]);

        $this->actingAs($buyer)->get($this->formUrl($order, $key))
            ->assertRedirect("/profile/reports/{$report->id}");
    }

    public function test_the_database_refuses_a_second_report_for_the_same_key(): void
    {
        [$order, $key, $buyer] = $this->paidOrderWithKey();
        KeyReport::factory()->create(['order_id' => $order->id, 'game_key_id' => $key->id, 'buyer_id' => $buyer->id]);

        $this->expectException(QueryException::class);

        KeyReport::factory()->create(['order_id' => $order->id, 'game_key_id' => $key->id, 'buyer_id' => $buyer->id]);
    }

    // --- Validation --------------------------------------------------------

    public function test_the_reason_must_belong_to_the_closed_list(): void
    {
        [$order, $key, $buyer] = $this->paidOrderWithKey();

        $this->report($buyer, $order, $key, ['reason' => 'other'])->assertSessionHasErrors('reason');
        $this->report($buyer, $order, $key, ['reason' => ''])->assertSessionHasErrors('reason');

        foreach (KeyReportReason::cases() as $reason) {
            $this->assertNotEmpty($reason->label());
        }

        $this->assertSame(0, KeyReport::query()->count());
    }

    public function test_the_description_is_required_and_limited_to_1000_characters(): void
    {
        [$order, $key, $buyer] = $this->paidOrderWithKey();

        $this->report($buyer, $order, $key, ['description' => ''])
            ->assertSessionHasErrors(['description' => 'Décris le problème rencontré.']);
        $this->report($buyer, $order, $key, ['description' => '   '])->assertSessionHasErrors('description');
        $this->report($buyer, $order, $key, ['description' => str_repeat('a', 1001)])
            ->assertSessionHasErrors(['description' => 'Ta description ne peut pas dépasser 1000 caractères.']);
        $this->assertSame(0, KeyReport::query()->count());

        $this->report($buyer, $order, $key, ['description' => str_repeat('é', 1000)])->assertSessionHasNoErrors();
        $this->assertSame(1000, mb_strlen(KeyReport::query()->sole()->description));
    }

    // --- Capture -----------------------------------------------------------

    public function test_the_screenshot_is_optional(): void
    {
        [$order, $key, $buyer] = $this->paidOrderWithKey();

        $this->report($buyer, $order, $key, ['screenshot' => null])->assertSessionHasNoErrors();

        $this->assertNull(KeyReport::query()->sole()->screenshot_path);
    }

    public function test_the_screenshot_is_stored_on_the_private_disk_only(): void
    {
        [$order, $key, $buyer] = $this->paidOrderWithKey();
        $file = $this->image('erreur.png');

        $this->report($buyer, $order, $key, ['screenshot' => $file])->assertSessionHasNoErrors();

        $path = KeyReport::query()->sole()->screenshot_path;
        $this->assertNotNull($path);
        // Nom généré : celui du fichier envoyé n'est jamais repris.
        $this->assertStringNotContainsString('erreur', $path);
        $this->assertStringEndsWith('.png', $path);
        Storage::disk(KeyReport::DISK)->assertExists($path);
        Storage::disk('public')->assertMissing($path);
        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->assertSame('private', config('filesystems.disks.key_reports.visibility'));
        $this->assertStringNotContainsString(
            'app'.DIRECTORY_SEPARATOR.'public',
            (string) config('filesystems.disks.key_reports.root'),
        );
    }

    public function test_a_screenshot_of_exactly_2_mb_is_accepted_and_a_bigger_one_refused(): void
    {
        [$order, $key, $buyer] = $this->paidOrderWithKey();

        $this->report($buyer, $order, $key, ['screenshot' => $this->image('a.jpg', 2049)])
            ->assertSessionHasErrors(['screenshot' => 'La capture ne peut pas dépasser 2 Mo.']);
        $this->assertSame(0, KeyReport::query()->count());
        $this->assertSame([], Storage::disk(KeyReport::DISK)->allFiles());

        $this->report($buyer, $order, $key, ['screenshot' => $this->image('a.jpg', 2048)])
            ->assertSessionHasNoErrors();
        $this->assertSame(1, KeyReport::query()->count());
    }

    public function test_only_raster_images_are_accepted_as_screenshot(): void
    {
        [$order, $key, $buyer] = $this->paidOrderWithKey();

        $refused = [
            'pdf' => UploadedFile::fake()->create('capture.pdf', 10, 'application/pdf'),
            'svg' => UploadedFile::fake()->createWithContent('capture.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'),
            'php' => UploadedFile::fake()->createWithContent('capture.php', '<?php echo 1;'),
        ];

        // Un vrai fichier texte renommé en .png : la validation lit son contenu, pas son nom.
        $disguised = tempnam(sys_get_temp_dir(), 'capture');
        file_put_contents($disguised, 'pas une image');
        $refused['text renamed png'] = new UploadedFile($disguised, 'capture.png', 'image/png', null, true);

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

        foreach (['jpg', 'jpeg', 'png', 'webp'] as $extension) {
            [$o, $k, $b] = $this->paidOrderWithKey();
            $this->report($b, $o, $k, ['screenshot' => $this->image("capture.{$extension}")])
                ->assertSessionHasNoErrors();
        }

        $this->assertSame(4, KeyReport::query()->count());
    }

    public function test_a_refused_report_leaves_no_file_behind(): void
    {
        [$order, $key, $buyer] = $this->paidOrderWithKey(daysAgo: 30);

        $this->report($buyer, $order, $key, ['screenshot' => $this->image('a.png')])
            ->assertSessionHasErrors('report');

        $this->assertSame([], Storage::disk(KeyReport::DISK)->allFiles());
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
            $this->assertStringStartsWith('image/png', $response->headers->get('Content-Type'));
            $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
            $this->assertStringContainsString('private', $response->headers->get('Cache-Control'));
        }

        $denied = [
            'another buyer' => User::factory()->create(),
            'another seller' => User::factory()->seller()->create(),
        ];

        foreach ($denied as $label => $user) {
            $this->actingAs($user)->get($url)->assertForbidden();
        }
    }

    public function test_a_guest_cannot_reach_the_screenshot(): void
    {
        [$order, $key, $buyer] = $this->paidOrderWithKey();
        $this->report($buyer, $order, $key, ['screenshot' => $this->image('a.png')]);

        auth()->logout();
        $this->get('/reports/'.KeyReport::query()->sole()->id.'/screenshot')->assertRedirect('/login');
    }

    public function test_a_ggdeals_stock_screenshot_is_for_the_buyer_and_admins_only(): void
    {
        [$order, $key, $buyer] = $this->paidOrderWithKey(null);
        $this->report($buyer, $order, $key, ['screenshot' => $this->image('a.png')]);
        $url = '/reports/'.KeyReport::query()->sole()->id.'/screenshot';

        $this->actingAs($buyer)->get($url)->assertOk();
        $this->actingAs(User::factory()->admin()->create())->get($url)->assertOk();
        $this->actingAs(User::factory()->seller()->create())->get($url)->assertForbidden();
    }

    public function test_a_report_without_screenshot_or_with_a_missing_file_is_not_found(): void
    {
        [$order, $key, $buyer] = $this->paidOrderWithKey();
        $report = KeyReport::factory()->create(['order_id' => $order->id, 'game_key_id' => $key->id, 'buyer_id' => $buyer->id]);

        $this->actingAs($buyer)->get("/reports/{$report->id}/screenshot")->assertNotFound();

        $report->update(['screenshot_path' => 'absent.png']);
        $this->actingAs($buyer)->get("/reports/{$report->id}/screenshot")->assertNotFound();
    }

    // --- Suivi -------------------------------------------------------------

    public function test_the_follow_up_shows_the_status_and_the_message_history_to_the_buyer_only(): void
    {
        $seller = User::factory()->seller()->create();
        [$order, $key, $buyer] = $this->paidOrderWithKey($seller);
        $this->report($buyer, $order, $key, ['description' => 'Clé refusée.', 'screenshot' => $this->image('a.png')]);
        $report = KeyReport::query()->sole();
        KeyReportMessage::query()->create([
            'key_report_id' => $report->id, 'author_id' => $seller->id, 'author_role' => 'seller', 'body' => 'Je regarde.',
        ]);

        $this->actingAs($buyer)->get("/profile/reports/{$report->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Profile/Reports/Show')
                ->where('report.status', 'open')
                ->where('report.status_label', 'Ouvert')
                ->where('report.is_resolved', false)
                ->where('report.seller_name', $seller->sellerPublicName())
                ->where('report.screenshot_url', url("/reports/{$report->id}/screenshot"))
                ->has('report.history', 2)
                ->where('report.history.0.role', 'buyer')
                ->where('report.history.0.body', 'Clé refusée.')
                ->where('report.history.1.role', 'seller')
                ->where('report.history.1.body', 'Je regarde.')
                ->where('report.history.1.author', 'Le vendeur'));

        $this->actingAs($seller)->get("/profile/reports/{$report->id}")->assertForbidden();
        $this->actingAs(User::factory()->create())->get("/profile/reports/{$report->id}")->assertForbidden();
    }

    public function test_the_follow_up_never_exposes_the_key_code_or_the_storage_path(): void
    {
        [$order, $key, $buyer] = $this->paidOrderWithKey();
        $this->report($buyer, $order, $key, ['screenshot' => $this->image('a.png')]);
        $report = KeyReport::query()->sole();

        $response = $this->actingAs($buyer)->get("/profile/reports/{$report->id}")->assertOk();

        $this->assertNoKeyCodeIn($response, $key);
        $this->assertStringNotContainsString($report->screenshot_path, $response->getContent());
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

        $this->actingAs($buyer)->get('/profile/reports')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Profile/Reports/Index')
                ->has('reports.data', 2)
                ->where('reports.data.0.id', $newer->id)
                ->where('reports.data.0.status', 'rejected')
                ->where('reports.data.0.respond_before', null)
                ->where('reports.data.1.id', $older->id)
                ->where('reports.data.1.status', 'open')
                ->where('reports.data.1.seller_name', 'ggdeals')
                ->where('reports.data.1.url', url("/profile/reports/{$older->id}")));
    }

    public function test_my_reports_requires_a_login(): void
    {
        $this->get('/profile/reports')->assertRedirect('/login');
    }

    // --- Depuis la commande -----------------------------------------------

    public function test_each_key_of_a_paid_order_gets_a_report_button_while_the_guarantee_runs(): void
    {
        $buyer = User::factory()->create();
        $first = GamesKeys::factory()->sold()->create();
        $second = GamesKeys::factory()->sold()->create();
        $order = $this->paidOrder([[$first, 10.0], [$second, 12.0]], now()->subDays(3), $buyer);

        $lines = fn (): array => $this->props($this->actingAs($buyer)->get("/profile/orders/{$order->id}")->assertOk())['order']['lines'];

        $this->assertSame([true, true], array_column($lines(), 'can_report'));
        $this->assertSame([null, null], array_column($lines(), 'report'));
        $this->assertSame($this->formUrl($order, $first), parse_url($lines()[0]['report_url'], PHP_URL_PATH));
        $this->assertSame([$first->id, $second->id], array_column($lines(), 'game_key_id'));

        $this->report($buyer, $order, $first)->assertSessionHasNoErrors();
        $report = KeyReport::query()->sole();

        $after = $lines();
        $this->assertSame([false, true], array_column($after, 'can_report'));
        $this->assertSame(['id' => $report->id, 'status' => 'open', 'url' => url("/profile/reports/{$report->id}")], $after[0]['report']);
    }

    public function test_the_report_button_disappears_after_the_delay_and_for_unpaid_orders(): void
    {
        [$old, , $buyer] = $this->paidOrderWithKey(daysAgo: 15);
        $key = GamesKeys::factory()->reserved()->create();
        $pending = $this->pendingOrder([[$key, 10.0]], $buyer);

        $oldProps = $this->props($this->actingAs($buyer)->get("/profile/orders/{$old->id}")->assertOk())['order'];
        $this->assertFalse($oldProps['lines'][0]['can_report']);
        $this->assertFalse($oldProps['guarantee']['active']);
        $this->assertSame(14, $oldProps['guarantee']['days']);

        $pendingProps = $this->props($this->actingAs($buyer)->get("/profile/orders/{$pending->id}")->assertOk())['order'];
        $this->assertFalse($pendingProps['lines'][0]['can_report']);
        $this->assertNull($pendingProps['guarantee']['ends_at']);
    }

    public function test_the_order_exposes_the_end_of_the_guarantee(): void
    {
        [$order, , $buyer] = $this->paidOrderWithKey(daysAgo: 2);

        $guarantee = $this->props($this->actingAs($buyer)->get("/profile/orders/{$order->id}")->assertOk())['order']['guarantee'];

        $this->assertTrue($guarantee['active']);
        $this->assertTrue(Carbon::parse($guarantee['ends_at'])->equalTo(now()->addDays(12)));
    }

    // --- Page Garantie -----------------------------------------------------

    public function test_the_guarantee_page_is_public_and_named_warranty(): void
    {
        $this->assertSame('/garantie', route('warranty', absolute: false));

        $this->get('/garantie')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Warranty/Show')
                ->where('guarantee_days', 14)
                ->where('respond_within_hours', 72));
    }

    public function test_the_guarantee_page_follows_the_configured_delay(): void
    {
        config(['ggdeals.guarantee_days' => 21]);

        $this->get('/garantie')->assertInertia(fn (Assert $page) => $page->where('guarantee_days', 21));
    }

    public function test_the_checkout_link_to_the_guarantee_is_now_available(): void
    {
        $key = GamesKeys::factory()->create();
        $buyer = User::factory()->create();
        $this->actingAs($buyer)->postJson(route('cart.items.store'), ['offer_id' => $key->id])->assertOk();

        $this->get(route('cart.checkout'))
            ->assertInertia(fn (Assert $page) => $page->where('waiver.warranty_url', route('warranty')));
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

    public function test_an_open_report_does_not_change_the_seller_sales_count_yet(): void
    {
        // Le comptage des ventes en litige est traité avec le traitement des litiges (MVP-06).
        $seller = User::factory()->seller()->create();
        [$order, $key, $buyer] = $this->paidOrderWithKey($seller);

        $this->report($buyer, $order, $key)->assertSessionHasNoErrors();

        $this->assertSame(1, GamesKeys::query()->countedAsSales()->where('user_id', $seller->id)->count());
    }
}
