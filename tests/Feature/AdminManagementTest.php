<?php

namespace Tests\Feature;

use App\Enums\SellerStatus;
use App\Enums\UserRole;
use App\Exceptions\AccountActionRefused;
use App\Models\Games;
use App\Models\GamesKeys;
use App\Models\SellerProfile;
use App\Models\User;
use App\Services\UserAccountService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsSales;
use Tests\TestCase;

class AdminManagementTest extends TestCase
{
    use BuildsSales, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create(['name' => 'Ada Admin', 'email' => 'ada@ggdeals.test']);
    }

    public function test_users_can_be_searched_with_the_contract_fields(): void
    {
        User::factory()->create(['name' => 'Zoe Martin', 'email' => 'zoe@example.test']);
        User::factory()->create(['name' => 'Yann Petit', 'email' => 'yann@example.test']);
        User::factory()->create(['seller_status' => SellerStatus::PENDING]);

        $response = $this->actingAs($this->admin)->get('/admin/users?search=zoe')->assertOk();

        $this->assertSame('Admin/Users/Index', $this->pageName($response));
        $props = $this->props($response);
        $this->assertSame(1, $props['users']['total']);
        $this->assertSame('zoe', $props['filters']['search']);
        $this->assertSame(1, $props['pending_seller_requests']);
        $this->assertSame(
            ['id', 'name', 'email', 'role', 'seller_status', 'suspended', 'anonymized', 'seller_profile', 'created_at'],
            array_keys($props['users']['data'][0]),
        );
        $this->assertFalse($props['users']['data'][0]['suspended']);
    }

    public function test_an_admin_can_change_a_role(): void
    {
        $user = User::factory()->create();
        SellerProfile::factory()->create(['user_id' => $user->id]);

        $this->actingAs($this->admin)
            ->patch("/admin/users/{$user->id}/role", ['role' => 'seller'])
            ->assertSessionHas('success');

        $user->refresh();
        $this->assertSame(UserRole::SELLER, $user->role);
        $this->assertSame(SellerStatus::APPROVED, $user->seller_status);
    }

    public function test_a_pending_candidate_cannot_be_made_seller_by_a_role_change(): void
    {
        $candidate = User::factory()->pendingSeller()->create();
        $buyer = User::factory()->create();

        $this->actingAs($this->admin)
            ->patch("/admin/users/{$candidate->id}/role", ['role' => 'seller'])
            ->assertSessionHas('error', 'Valide d’abord sa demande vendeur dans la revue.');

        $this->actingAs($this->admin)
            ->patch("/admin/users/{$buyer->id}/role", ['role' => 'seller'])
            ->assertSessionHas('error', 'Valide d’abord sa demande vendeur dans la revue.');

        $this->assertSame(UserRole::USER, $candidate->refresh()->role);
        $this->assertSame(UserRole::USER, $buyer->refresh()->role);
    }

    public function test_the_role_is_validated(): void
    {
        $user = User::factory()->create();

        $this->actingAs($this->admin)
            ->patch("/admin/users/{$user->id}/role", ['role' => 'superadmin'])
            ->assertSessionHasErrors('role');
    }

    public function test_removing_the_seller_role_keeps_the_keys(): void
    {
        $seller = User::factory()->seller()->create();
        $key = GamesKeys::factory()->forSeller($seller)->create();

        $this->actingAs($this->admin)->patch("/admin/users/{$seller->id}/role", ['role' => 'user']);

        $this->assertSame(UserRole::USER, $seller->refresh()->role);
        $this->assertModelExists($key);
    }

    public function test_an_admin_cannot_change_their_own_role(): void
    {
        User::factory()->admin()->create();

        $this->actingAs($this->admin)
            ->patch("/admin/users/{$this->admin->id}/role", ['role' => 'user'])
            ->assertSessionHas('error', 'Tu ne peux pas changer ton propre rôle.');

        $this->assertSame(UserRole::ADMIN, $this->admin->refresh()->role);
    }

    public function test_the_last_admin_cannot_lose_the_role_even_if_a_suspended_admin_remains(): void
    {
        $suspended = User::factory()->admin()->suspended()->create();

        try {
            app(UserAccountService::class)->changeRole($suspended, $this->admin, UserRole::SELLER);
            $this->fail('Le retrait aurait dû être refusé.');
        } catch (AccountActionRefused $exception) {
            $this->assertSame('Impossible de retirer le rôle du dernier administrateur.', $exception->getMessage());
        }

        $this->assertSame(UserRole::ADMIN, $this->admin->refresh()->role);
    }

    public function test_an_admin_can_lose_the_role_when_another_admin_is_active(): void
    {
        $other = User::factory()->admin()->create();

        $this->actingAs($this->admin)
            ->patch("/admin/users/{$other->id}/role", ['role' => 'user'])
            ->assertSessionHas('success');

        $this->assertSame(UserRole::USER, $other->refresh()->role);
    }

    public function test_an_admin_cannot_suspend_themselves(): void
    {
        User::factory()->admin()->create();

        $this->actingAs($this->admin)
            ->patch("/admin/users/{$this->admin->id}/suspension", ['suspended' => true])
            ->assertSessionHas('error');

        $this->assertFalse($this->admin->refresh()->isSuspended());
    }

    public function test_the_last_active_admin_cannot_be_suspended(): void
    {
        $actor = User::factory()->admin()->suspended()->create();

        $this->expectException(AccountActionRefused::class);

        app(UserAccountService::class)->setSuspended($actor, $this->admin, true);
    }

    public function test_another_admin_can_be_suspended_when_one_stays_active(): void
    {
        $other = User::factory()->admin()->create();

        $this->actingAs($this->admin)
            ->patch("/admin/users/{$other->id}/suspension", ['suspended' => true])
            ->assertSessionHas('success');

        $this->assertTrue($other->refresh()->isSuspended());
    }

    public function test_a_suspension_can_be_lifted(): void
    {
        $user = User::factory()->suspended()->create();

        $this->actingAs($this->admin)
            ->patch("/admin/users/{$user->id}/suspension", ['suspended' => false])
            ->assertSessionHas('success');

        $this->assertFalse($user->refresh()->isSuspended());
    }

    public function test_the_suspension_flag_is_validated(): void
    {
        $user = User::factory()->create();

        $this->actingAs($this->admin)
            ->patch("/admin/users/{$user->id}/suspension", ['suspended' => 'peut-etre'])
            ->assertSessionHasErrors('suspended');
    }

    public function test_an_anonymized_account_cannot_be_managed(): void
    {
        $ghost = User::factory()->create(['anonymized_at' => now()]);

        $this->actingAs($this->admin)
            ->patch("/admin/users/{$ghost->id}/role", ['role' => 'admin'])
            ->assertSessionHas('error');

        $this->assertSame(UserRole::USER, $ghost->refresh()->role);
    }

    public function test_all_orders_are_listed_and_filterable_without_any_code(): void
    {
        $buyer = User::factory()->create(['name' => 'Bob Buyer']);
        $key = GamesKeys::factory()->sold()->create();
        $paid = $this->paidOrder([[$key, 12]], now(), $buyer);
        $this->pendingOrder([[GamesKeys::factory()->reserved()->create(), 5]]);

        $response = $this->actingAs($this->admin)->get('/admin/orders?status=paid')->assertOk();

        $this->assertSame('Admin/Orders/Index', $this->pageName($response));
        $props = $this->props($response);
        $this->assertSame([$paid->id], array_column($props['orders']['data'], 'id'));
        $this->assertSame(
            ['id', 'buyer_name', 'created_at', 'paid_at', 'total_price', 'status', 'items_count'],
            array_keys($props['orders']['data'][0]),
        );
        $this->assertSame('Bob Buyer', $props['orders']['data'][0]['buyer_name']);
        $this->assertSame(1, $props['orders']['data'][0]['items_count']);
        $this->assertSame('paid', $props['filters']['status']);
        $this->assertNoKeyCodeIn($response, $key);
    }

    public function test_offers_are_searchable_without_any_code(): void
    {
        $seller = User::factory()->seller()->create(['name' => 'Sam Seller']);
        $wanted = GamesKeys::factory()->forSeller($seller)->create([
            'game_id' => Games::factory()->create(['name' => 'Stardew Valley'])->id,
            'price' => 11.5,
        ]);
        $stock = GamesKeys::factory()->create([
            'game_id' => Games::factory()->create(['name' => 'Terraria'])->id,
        ]);

        $response = $this->actingAs($this->admin)->get('/admin/keys?search=stardew')->assertOk();

        $this->assertSame('Admin/Keys/Index', $this->pageName($response));
        $props = $this->props($response);
        $this->assertSame([$wanted->id], array_column($props['keys']['data'], 'id'));
        $this->assertSame(
            ['id', 'game_name', 'seller_name', 'launcher', 'launcher_label', 'price', 'promotion', 'status', 'created_at', 'can_change'],
            array_keys($props['keys']['data'][0]),
        );
        $this->assertSame('Sam Seller', $props['keys']['data'][0]['seller_name']);
        $this->assertNoKeyCodeIn($response, $wanted);

        $all = $this->actingAs($this->admin)->get('/admin/keys');
        $this->assertSame('ggdeals', collect($this->props($all)['keys']['data'])->firstWhere('id', $stock->id)['seller_name']);
        $this->assertNoKeyCodeIn($all, $wanted, $stock);
    }

    public function test_offers_tell_if_they_can_change(): void
    {
        $free = GamesKeys::factory()->create();
        $sold = GamesKeys::factory()->sold()->create();
        $attached = GamesKeys::factory()->create();
        $this->pendingOrder([[$attached, 5]]);

        $keys = collect($this->props($this->actingAs($this->admin)->get('/admin/keys'))['keys']['data'])->keyBy('id');

        $this->assertTrue($keys[$free->id]['can_change']);
        $this->assertFalse($keys[$sold->id]['can_change']);
        $this->assertFalse($keys[$attached->id]['can_change']);
    }

    public function test_searches_take_percent_and_underscore_literally(): void
    {
        User::factory()->create(['name' => 'Zoe Martin']);
        $wanted = User::factory()->create(['name' => 'Remise 50%_plus']);
        GamesKeys::factory()->create(['game_id' => Games::factory()->create(['name' => 'Portal'])->id]);
        $game = GamesKeys::factory()->create(['game_id' => Games::factory()->create(['name' => 'Tom_Clancy'])->id]);

        $users = $this->props($this->actingAs($this->admin)->get('/admin/users?search='.urlencode('%')))['users'];
        $this->assertSame([$wanted->id], array_column($users['data'], 'id'));

        $keys = $this->props($this->actingAs($this->admin)->get('/admin/keys?search=_'))['keys'];
        $this->assertSame([$game->id], array_column($keys['data'], 'id'));
    }

    public function test_an_available_offer_can_be_withdrawn(): void
    {
        $key = GamesKeys::factory()->forSeller(User::factory()->seller()->create())->create();

        $this->actingAs($this->admin)->delete("/admin/keys/{$key->id}")->assertSessionHas('success');

        $this->assertModelMissing($key);
    }

    public function test_a_sold_or_reserved_offer_cannot_be_withdrawn(): void
    {
        foreach ([GamesKeys::factory()->sold()->create(), GamesKeys::factory()->reserved()->create()] as $key) {
            $this->actingAs($this->admin)->delete("/admin/keys/{$key->id}")->assertSessionHas('error');
            $this->assertModelExists($key);
        }
    }

    public function test_an_admin_seller_does_not_see_codes_in_seller_lists(): void
    {
        $key = GamesKeys::factory()->forSeller($this->admin)->create();

        $this->assertNoKeyCodeIn($this->actingAs($this->admin)->get('/seller/keys'), $key);
    }

    public function test_admin_lists_run_a_constant_number_of_queries(): void
    {
        $seller = User::factory()->seller()->create();
        $this->paidOrder([[GamesKeys::factory()->sold()->forSeller($seller)->create(), 5]]);

        $queries = function (): array {
            return collect(['/admin/keys', '/admin/orders', '/admin/users'])->map(function (string $url): int {
                DB::flushQueryLog();
                DB::enableQueryLog();
                $this->actingAs($this->admin)->get($url);
                $count = count(DB::getQueryLog());
                DB::disableQueryLog();

                return $count;
            })->all();
        };

        $before = $queries();

        foreach (range(1, 5) as $index) {
            $this->paidOrder([[GamesKeys::factory()->sold()->forSeller(User::factory()->seller()->create())->create(), 5]]);
        }

        $this->assertSame($before, $queries());
    }
}
