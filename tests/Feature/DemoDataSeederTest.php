<?php

namespace Tests\Feature;

use App\Enums\GameKeyStatus;
use App\Enums\KeyReportStatus;
use App\Enums\Launcher;
use App\Enums\SellerStatus;
use App\Enums\SellerType;
use App\Enums\StatusEnum;
use App\Enums\UserRole;
use App\Models\Games;
use App\Models\GamesKeys;
use App\Models\KeyReport;
use App\Models\Order;
use App\Models\SellerProfile;
use App\Models\SellerRating;
use App\Models\User;
use App\Rules\Iban;
use App\Rules\Siren;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\Support\BuildsSales;
use Tests\Support\FakesSeedApis;
use Tests\TestCase;

/**
 * Contenu de la seed complète, sur des réponses RAWG, Steam et CheapShark simulées.
 */
class DemoDataSeederTest extends TestCase
{
    use BuildsSales, FakesSeedApis, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Les pièces d'identité fictives de la démo ne vont pas sur le vrai disque.
        Storage::fake(SellerProfile::DISK);
        Storage::fake(KeyReport::DISK);
        $this->fakeSeedApis();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_demo_accounts_exist_with_their_role_and_state(): void
    {
        $expected = [
            'test@example.com' => UserRole::USER,
            'acheteur@ggdeals.test' => UserRole::USER,
            'client@ggdeals.test' => UserRole::USER,
            'candidat@ggdeals.test' => UserRole::USER,
            'refuse@ggdeals.test' => UserRole::USER,
            'suspendu@ggdeals.test' => UserRole::USER,
            'vendeur@ggdeals.test' => UserRole::SELLER,
            'vendeuse@ggdeals.test' => UserRole::SELLER,
            'debutant@ggdeals.test' => UserRole::SELLER,
            'admin@ggdeals.test' => UserRole::ADMIN,
            'admin2@ggdeals.test' => UserRole::ADMIN,
        ];

        foreach ($expected as $email => $role) {
            $user = User::query()->where('email', $email)->sole();

            $this->assertSame($role, $user->role, $email);
            $this->assertTrue(Hash::check('password', $user->password), $email);
        }

        $this->assertSame(SellerStatus::PENDING, $this->user('candidat')->seller_status);
        $this->assertSame(SellerStatus::REJECTED, $this->user('refuse')->seller_status);
        $this->assertSame(SellerStatus::APPROVED, $this->user('debutant')->seller_status);
        $this->assertTrue($this->user('suspendu')->isSuspended());
        $this->assertSame(1, User::query()->where('seller_status', SellerStatus::PENDING)->count());
    }

    public function test_seller_profiles_match_the_demo_story(): void
    {
        $neokeys = $this->user('vendeuse')->sellerProfile;
        $this->assertSame(SellerType::PROFESSIONAL, $neokeys->type);
        $this->assertSame('NeoKeys', $neokeys->company_name);
        $this->assertTrue(Siren::isValid($neokeys->siren));
        $this->assertTrue($neokeys->isComplete());

        $individual = $this->user('vendeur')->sellerProfile;
        $this->assertSame(SellerType::INDIVIDUAL, $individual->type);
        $this->assertNotNull($individual->pseudo);
        $this->assertTrue($individual->isComplete());

        // Dossier complet en attente, avec sa pièce sur le disque privé.
        $candidate = $this->user('candidat');
        $this->assertTrue($candidate->hasCompleteSellerProfile());
        $this->assertSame(SellerStatus::PENDING, $candidate->seller_status);
        $this->assertTrue(Iban::isValid($candidate->sellerProfile->iban));
        Storage::disk(SellerProfile::DISK)->assertExists($candidate->sellerProfile->identity_document_path);

        // Refus motivé, que le demandeur voit.
        $refused = $this->user('refuse')->sellerProfile;
        $this->assertNotNull($refused->rejection_reason);
        $this->assertFalse($refused->isComplete());

        // Vendeur d'avant l'inscription vérifiée : bannière, ajout de clé bloqué.
        $beginner = $this->user('debutant');
        $this->assertNull($beginner->sellerProfile);
        $this->assertTrue($beginner->needsSellerProfile());

        // Le compte fermé par le service n'a plus aucune donnée d'identité.
        $this->assertSame(0, SellerProfile::query()->whereIn('user_id', User::query()->whereNotNull('anonymized_at')->pluck('id'))->count());
        Storage::disk(SellerProfile::DISK)->assertMissing('identity/demo-ancien.vendeur.pdf');
    }

    public function test_the_anonymized_account_was_closed_by_the_service_and_keeps_its_sales(): void
    {
        $former = User::query()->whereNotNull('anonymized_at')->sole();

        $this->assertSame('Utilisateur supprimé', $former->name);
        $this->assertStringEndsWith('@'.User::ANONYMIZED_EMAIL_DOMAIN, $former->email);
        $this->assertSame(UserRole::USER, $former->role);
        $this->assertFalse($former->gameKeys()->where('status', GameKeyStatus::AVAILABLE)->exists());

        $order = Order::query()
            ->where('status', StatusEnum::PAID)
            ->whereHas('gameKeys', fn ($keys) => $keys->where('user_id', $former->id))
            ->whereBelongsTo($this->user('acheteur'))
            ->firstOrFail();
        $key = $order->gameKeys()->where('user_id', $former->id)->firstOrFail();

        $line = collect($this->props($this->actingAs($this->user('acheteur'))->get("/profile/orders/{$order->id}")->assertOk())['order']['lines'])
            ->firstWhere('id', $key->pivot->id);

        $this->assertSame($key->code, $line['code']);
        $this->assertSame('Utilisateur supprimé', $line['seller_name']);
    }

    public function test_seller_ratings_are_varied_and_the_beginner_has_none(): void
    {
        $scores = SellerRating::query()->where('seller_id', $this->user('vendeur')->id)->pluck('rating');

        $this->assertGreaterThanOrEqual(3, $scores->count());
        $this->assertGreaterThanOrEqual(4, $scores->unique()->count());
        // « vendeuse@ » reste un nouveau vendeur : 2 notes seulement.
        $this->assertSame(2, SellerRating::query()->where('seller_id', $this->user('vendeuse')->id)->count());
        $this->assertSame(0, SellerRating::query()->where('seller_id', $this->user('debutant')->id)->count());
        // Les notes ne portent que sur des commandes payées de l'acheteur et de ses clés.
        $this->assertSame(0, SellerRating::query()->whereDoesntHave('order', fn ($orders) => $orders
            ->where('status', StatusEnum::PAID)->whereColumn('orders.user_id', 'seller_ratings.buyer_id'))->count());
        // Il reste des commandes récentes à noter pour la démonstration.
        $this->assertTrue(Order::query()->whereBelongsTo($this->user('acheteur'))->where('status', StatusEnum::PAID)
            ->where('paid_at', '>=', now()->subDays(7))->whereDoesntHave('ratings')->exists());
    }

    public function test_the_buyer_has_open_contested_refunded_and_rejected_key_reports_within_the_guarantee(): void
    {
        $buyer = $this->user('acheteur');
        $reports = KeyReport::query()->with('order')->get();

        $this->assertCount(4, $reports);
        $this->assertTrue($reports->every(fn (KeyReport $report): bool => $report->buyer_id === $buyer->id
            && $report->order->user_id === $buyer->id
            && $report->order->isPaid()
            && $report->order->paid_at->gte(now()->subDays(14))));

        $open = $reports->sole(fn (KeyReport $report): bool => $report->status === KeyReportStatus::OPEN);
        $resolved = $reports->sole(fn (KeyReport $report): bool => $report->status === KeyReportStatus::REJECTED);
        $contested = $reports->sole(fn (KeyReport $report): bool => $report->status === KeyReportStatus::SELLER_REPLIED);
        $refunded = $reports->sole(fn (KeyReport $report): bool => $report->status === KeyReportStatus::REFUNDED);

        $this->assertSame(KeyReportStatus::OPEN, $open->status);
        $this->assertSame($this->user('vendeur')->id, $open->seller_id);
        $this->assertTrue($open->respond_before->equalTo($open->created_at->addHours(72)));
        // Le litige en cours de « vendeur@ » n'est pas déjà échu : la commande planifiée ne le rembourse pas.
        $this->assertTrue($open->respond_before->isFuture());
        $this->assertSame($this->user('vendeur')->id, $contested->seller_id);
        $this->assertSame(1, $contested->messages()->count());
        $this->assertStringStartsWith('re_demo_', $refunded->stripe_refund_id);
        $this->assertNotNull($refunded->resolved_at);
        $this->assertSame(1, $refunded->messages()->count());
        $this->assertSame(4, $reports->pluck('game_key_id')->unique()->count());
        $this->assertNull($resolved->seller_id);
        $this->assertSame(KeyReportStatus::REJECTED, $resolved->status);
        $this->assertNotNull($resolved->resolved_at);
        $this->assertSame(1, $resolved->messages()->count());

        // L'acheteur les retrouve dans « Mes signalements », et la capture n'est lisible que par les bonnes personnes.
        $this->actingAs($buyer)->get('/profile/reports')->assertOk()
            ->assertInertia(fn ($page) => $page->has('reports.data', 4));
        $this->actingAs($buyer)->get("/profile/reports/{$open->id}")->assertOk();

        // « vendeur@ » retrouve ses litiges, et l'admin celui à trancher.
        $this->actingAs($this->user('vendeur'))->get('/seller/disputes')->assertOk()
            ->assertInertia(fn ($page) => $page->has('disputes.data', 3)->where('dispute_counts.seller', 1));
        $this->actingAs($this->user('admin'))->get('/admin/disputes')->assertOk()
            ->assertInertia(fn ($page) => $page->has('disputes.data', 1)->where('disputes.data.0.id', $contested->id));

        if ($open->screenshot_path !== null) {
            Storage::disk(KeyReport::DISK)->assertExists($open->screenshot_path);
            $this->actingAs($buyer)->get("/reports/{$open->id}/screenshot")->assertOk();
            $this->actingAs($this->user('vendeur'))->get("/reports/{$open->id}/screenshot")->assertOk();
            $this->actingAs($this->user('client'))->get("/reports/{$open->id}/screenshot")->assertForbidden();
        }
    }

    public function test_the_catalogue_comes_from_rawg_only(): void
    {
        $this->assertFalse(Games::query()->where('licence', 'not like', 'RAWG-%')->exists());
        $this->assertSame(16, Games::query()->whereNotNull('steam_id')->count());
        $this->assertFalse(Games::query()->whereDoesntHave('types')->exists());
        $this->assertFalse(Games::query()->whereNull('image')->exists());
    }

    public function test_the_ggdeals_stock_is_priced_from_cheapshark_and_absent_without_a_price(): void
    {
        foreach (Games::query()->get() as $game) {
            $stock = GamesKeys::query()->where('game_id', $game->id)->whereNull('user_id')->where('status', GameKeyStatus::AVAILABLE)->get();

            if ($game->steam_id % 4 === 0) {
                $this->assertFalse(GamesKeys::query()->where('game_id', $game->id)->whereNull('user_id')->exists(), $game->name);

                continue;
            }

            $this->assertGreaterThanOrEqual(5, $stock->count());
            $this->assertLessThanOrEqual(10, $stock->count());
            $this->assertEqualsWithDelta(round($this->cheapSharkPrice($game->steam_id) * 1.10, 2), (float) $stock->first()->price, 0.001);
            $this->assertTrue($stock->every(fn (GamesKeys $key): bool => $key->promotion === null));
        }
    }

    public function test_seller_offers_are_close_to_the_cheapshark_price_with_and_without_promotion(): void
    {
        $offers = GamesKeys::query()->with('game')->whereNotNull('user_id')->get();

        foreach ($offers->filter(fn (GamesKeys $key): bool => $key->game->steam_id % 4 !== 0) as $key) {
            $reference = $this->cheapSharkPrice($key->game->steam_id);

            $this->assertGreaterThanOrEqual(round($reference * 0.85, 2) - 0.01, (float) $key->price);
            $this->assertLessThanOrEqual(round($reference * 1.15, 2) + 0.01, (float) $key->price);
        }

        $this->assertTrue($offers->contains(fn (GamesKeys $key): bool => $key->game->steam_id % 4 === 0), 'offre sur un jeu sans prix CheapShark');
        $this->assertTrue($offers->contains(fn (GamesKeys $key): bool => $key->promotion === null));
        $this->assertTrue($offers->whereNotNull('promotion')->isNotEmpty());
        $this->assertTrue($offers->whereNotNull('promotion')->every(fn (GamesKeys $key): bool => $key->promotion >= 5
            && $key->promotion <= 80
            && $key->promotion % 5 === 0));
    }

    public function test_every_status_exists_for_sellers_and_in_the_stock(): void
    {
        foreach (GameKeyStatus::cases() as $status) {
            $this->assertTrue(GamesKeys::query()->whereNull('user_id')->where('status', $status)->exists(), "stock {$status->value}");
            $this->assertTrue(GamesKeys::query()->whereNotNull('user_id')->where('status', $status)->exists(), "vendeurs {$status->value}");
            $this->assertTrue($this->user('vendeur')->gameKeys()->where('status', $status)->exists(), "vendeur {$status->value}");
        }

        $this->assertGreaterThan(15, $this->user('vendeur')->gameKeys()->count());
    }

    public function test_codes_are_unique_after_normalization_encrypted_and_hashed(): void
    {
        $keys = GamesKeys::query()->get();

        $this->assertSame($keys->count(), $keys->map(fn (GamesKeys $key): string => GamesKeys::normalizeCode($key->code))->unique()->count());
        $this->assertTrue($keys->every(fn (GamesKeys $key): bool => $key->code_hash === GamesKeys::hashCode($key->code)));

        $raw = DB::table('game_key')->where('id', $keys->first()->id)->value('code');
        $this->assertNotSame($keys->first()->code, $raw);
    }

    public function test_orders_cover_ninety_days_today_and_the_period_boundaries(): void
    {
        $this->assertGreaterThanOrEqual(60, Order::query()->count());
        $this->assertTrue(Order::query()->where('status', StatusEnum::PAID)->exists());
        $this->assertTrue(Order::query()->where('status', StatusEnum::AWAITING_PAYMENT)->exists());
        $this->assertTrue(Order::query()->where('status', StatusEnum::EXPIRED)->exists());
        $this->assertFalse(Order::query()->where('created_at', '<', now()->subDays(91))->exists());
        $this->assertTrue(Order::query()->where('status', StatusEnum::PAID)->where('paid_at', '>=', today())->exists());
        $this->assertFalse(Order::query()->whereDoesntHave('gameKeys')->exists());

        foreach ([7, 30, 90] as $period) {
            $start = CarbonImmutable::now()->subDays($period - 1)->startOfDay();

            $this->assertTrue(Order::query()->whereBetween('paid_at', [$start, $start->addHour()])->exists(), "début de {$period} jours");
            $this->assertTrue(Order::query()->whereBetween('paid_at', [$start->subHour(), $start->subSecond()])->exists(), "veille de {$period} jours");
        }
    }

    public function test_orders_mix_sellers_and_stock_and_cover_the_buyer_screens(): void
    {
        $this->assertTrue(Order::query()->get()->contains(function (Order $order): bool {
            $owners = $order->gameKeys->pluck('user_id');

            return $owners->contains(null) && $owners->filter()->unique()->count() >= 2;
        }));

        $buyer = $this->user('acheteur');
        $this->assertGreaterThan(10, $buyer->orders()->count());

        $admin = $this->user('admin');
        $this->assertTrue($admin->orders()->where('status', StatusEnum::PAID)->exists());
        $this->assertTrue($admin->orders()->where('status', StatusEnum::AWAITING_PAYMENT)->exists());

        $list = $this->props($this->actingAs($buyer)->get('/profile/orders?status=paid')->assertOk())['orders'];
        $this->assertGreaterThan(1, $list['last_page']);
        $this->assertTrue(collect($list['data'])->every(fn (array $order): bool => $order['status'] === StatusEnum::PAID->value));

        $pending = $buyer->orders()->where('status', StatusEnum::AWAITING_PAYMENT)->firstOrFail();
        $lines = $this->props($this->get("/profile/orders/{$pending->id}")->assertOk())['order']['lines'];
        $this->assertNull($lines[0]['code']);
    }

    public function test_the_stock_is_on_steam_and_seller_offers_cover_every_launcher(): void
    {
        $this->assertFalse(GamesKeys::query()->whereNull('user_id')->where('launcher', '!=', Launcher::STEAM)->exists());

        // « vendeur@ » est le compte de démonstration : ses offres couvrent à elles seules les cinq launchers.
        $onSale = GamesKeys::query()->onSale()->where('user_id', $this->user('vendeur')->id)->get()->map(fn (GamesKeys $key): string => $key->launcher->value)->unique();
        $this->assertCount(count(Launcher::cases()), $onSale, 'offres en vente');
        // Steam reste le launcher le plus courant des offres des vendeurs.
        $counts = GamesKeys::query()->whereNotNull('user_id')->get()->countBy(fn (GamesKeys $key): string => $key->launcher->value);
        $this->assertSame('steam', $counts->sortDesc()->keys()->first());

        // Le filtre du catalogue a de quoi répondre pour chaque launcher.
        foreach (Launcher::cases() as $launcher) {
            $games = $this->props($this->get(route('games.index', ['launchers' => [$launcher->value]]))->assertOk())['games'];
            $this->assertGreaterThan(0, $games['total'], $launcher->value);
        }

        // Les commandes payées de l'acheteur couvrent chaque launcher (guide d'activation).
        $bought = $this->user('acheteur')->orders()->where('status', StatusEnum::PAID)->with('gameKeys')->get()
            ->flatMap(fn (Order $order) => $order->gameKeys->map(fn (GamesKeys $key): string => $key->launcher->value))
            ->unique();
        $this->assertCount(count(Launcher::cases()), $bought, 'clés achetées par acheteur@');
    }

    public function test_key_statuses_prices_and_dates_follow_the_orders(): void
    {
        $this->assertSame(0, DB::table('products_orders')->select('game_key_id')->groupBy('game_key_id')->havingRaw('COUNT(*) > 1')->count());
        $this->assertFalse(GamesKeys::query()->whereDoesntHave('orders')->where('status', '!=', GameKeyStatus::AVAILABLE)->exists());

        foreach (Order::query()->with('gameKeys')->get() as $order) {
            $expected = match ($order->status) {
                StatusEnum::PAID => GameKeyStatus::SOLD,
                StatusEnum::EXPIRED => GameKeyStatus::AVAILABLE,
                default => GameKeyStatus::RESERVED,
            };

            foreach ($order->gameKeys as $key) {
                $this->assertSame($expected, $key->status);
                $this->assertEqualsWithDelta(
                    round((float) $key->price * (100 - (int) $key->promotion) / 100, 2),
                    (float) $key->pivot->unit_price,
                    0.001,
                );
            }

            $this->assertEqualsWithDelta((float) $order->total_price, $order->gameKeys->sum(fn (GamesKeys $key): float => (float) $key->pivot->unit_price) + (float) $order->service_fee, 0.001);

            if ($order->isPaid()) {
                $this->assertNotNull($order->paid_at);
                $this->assertTrue($order->paid_at->greaterThanOrEqualTo($order->created_at));
                $this->assertTrue($order->paid_at->lessThanOrEqualTo(now()));
            } else {
                $this->assertNull($order->paid_at);
            }
        }
    }

    public function test_each_demo_seller_has_sales_and_a_full_top_five_on_every_period(): void
    {
        foreach (['vendeur', 'vendeuse'] as $name) {
            foreach ([7, 30, 90] as $period) {
                $props = $this->props($this->actingAs($this->user($name))->get("/seller/stats?period={$period}")->assertOk());

                $this->assertTrue($props['has_sales'], "{$name} sur {$period} jours");
                $this->assertCount(5, $props['top_games'], "{$name} sur {$period} jours");
            }
        }

        $props = $this->props($this->actingAs($this->user('debutant'))->get('/seller/stats?period=90')->assertOk());
        $this->assertFalse($props['has_sales']);

        $keys = $this->props($this->actingAs($this->user('vendeur'))->get('/seller/keys')->assertOk())['keys'];
        $this->assertGreaterThan(1, $keys['last_page']);
    }

    public function test_the_admin_screens_have_data_to_show(): void
    {
        $this->actingAs($this->user('admin'));

        foreach ([7, 30, 90] as $period) {
            $props = $this->props($this->get("/admin?period={$period}")->assertOk());

            $this->assertTrue($props['has_sales']);
            $this->assertContains('Autres', array_column($props['sales_by_genre'], 'name'), "{$period} jours");
            $this->assertNotEmpty($props['top_sellers']);
            $this->assertNotEmpty($props['top_games']);
            $this->assertEqualsWithDelta($props['summary']['sales_volume'], collect($props['sales_by_genre'])->sum('revenue'), 0.001);
        }

        $props = $this->props($this->get('/admin?period=90')->assertOk());
        $this->assertTrue(collect($props['orders_by_status'])->every(fn (array $status): bool => $status['count'] > 0));
        $this->assertGreaterThan(0, $props['summary']['sellers_count']);
        $this->assertGreaterThan(0, $props['summary']['keys_sold']);

        $users = $this->props($this->get('/admin/users')->assertOk())['users']['data'];
        $this->assertSame(SellerStatus::PENDING->value, $users[0]['seller_status'] ?? null);

        $keys = $this->props($this->get('/admin/keys')->assertOk())['keys']['data'];
        $this->assertTrue(collect($keys)->contains('can_change', true));

        $this->assertNotEmpty($this->props($this->get('/admin/orders')->assertOk())['orders']['data']);
    }

    private function user(string $name): User
    {
        return User::query()->where('email', "{$name}@ggdeals.test")->sole();
    }
}
