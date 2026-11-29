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

    public function test_users_can_be_searched_and_pending_requests_are_counted(): void
    {
        User::factory()->create(['name' => 'Zoe Martin', 'email' => 'zoe@example.test']);
        User::factory()->create(['name' => 'Yann Petit', 'email' => 'yann@example.test']);
        User::factory()->create(['seller_status' => SellerStatus::PENDING]);
        $wanted = User::factory()->create(['name' => 'Remise 50%_plus']);

        $props = $this->props($this->actingAs($this->admin)->get('/admin/users?search=zoe')->assertOk());
        $this->assertSame(1, $props['users']['total']);
        $this->assertSame(1, $props['pending_seller_requests']);

        // % et _ sont pris littéralement.
        $users = $this->props($this->actingAs($this->admin)->get('/admin/users?search='.urlencode('%')))['users'];
        $this->assertSame([$wanted->id], array_column($users['data'], 'id'));
    }

    public function test_an_admin_changes_roles_but_a_pending_candidate_must_go_through_the_review(): void
    {
        $user = User::factory()->create();
        SellerProfile::factory()->create(['user_id' => $user->id]);

        $this->actingAs($this->admin)->patch("/admin/users/{$user->id}/role", ['role' => 'seller'])->assertSessionHas('success');
        $user->refresh();
        $this->assertSame(UserRole::SELLER, $user->role);
        $this->assertSame(SellerStatus::APPROVED, $user->seller_status);

        $key = GamesKeys::factory()->forSeller($user)->create();
        $sold = GamesKeys::factory()->forSeller($user)->sold()->create();
        $this->actingAs($this->admin)->patch("/admin/users/{$user->id}/role", ['role' => 'user']);
        $this->assertSame(UserRole::USER, $user->refresh()->role);
        // Il perd /seller/* : son offre disparait, sa clé vendue (et ses litiges) reste.
        $this->assertModelMissing($key);
        $this->assertModelExists($sold);

        $candidate = User::factory()->pendingSeller()->create();
        $buyer = User::factory()->create();
        foreach ([$candidate, $buyer] as $target) {
            $this->actingAs($this->admin)
                ->patch("/admin/users/{$target->id}/role", ['role' => 'seller'])
                ->assertSessionHas('error', 'Valide d’abord sa demande vendeur dans la revue.');
            $this->assertSame(UserRole::USER, $target->refresh()->role);
        }

        $this->actingAs($this->admin)->patch("/admin/users/{$buyer->id}/role", ['role' => 'superadmin'])->assertSessionHasErrors('role');

        $ghost = User::factory()->create(['anonymized_at' => now()]);
        $this->actingAs($this->admin)->patch("/admin/users/{$ghost->id}/role", ['role' => 'admin'])->assertSessionHas('error');
        $this->assertSame(UserRole::USER, $ghost->refresh()->role);
    }

    public function test_the_last_active_admin_is_protected_from_role_loss_and_suspension(): void
    {
        $this->actingAs($this->admin)
            ->patch("/admin/users/{$this->admin->id}/role", ['role' => 'user'])
            ->assertSessionHas('error', 'Tu ne peux pas changer ton propre rôle.');
        $this->actingAs($this->admin)
            ->patch("/admin/users/{$this->admin->id}/suspension", ['suspended' => true])
            ->assertSessionHas('error');
        $this->assertSame(UserRole::ADMIN, $this->admin->refresh()->role);
        $this->assertFalse($this->admin->isSuspended());

        // Un admin suspendu ne compte pas : le dernier admin actif reste protégé.
        $suspended = User::factory()->admin()->suspended()->create();
        try {
            app(UserAccountService::class)->changeRole($suspended, $this->admin, UserRole::SELLER);
            $this->fail('Le retrait aurait dû être refusé.');
        } catch (AccountActionRefused $exception) {
            $this->assertSame('Impossible de retirer le rôle du dernier administrateur.', $exception->getMessage());
        }

        try {
            app(UserAccountService::class)->setSuspended($suspended, $this->admin, true);
            $this->fail('La suspension aurait dû être refusée.');
        } catch (AccountActionRefused) {
            $this->assertFalse($this->admin->refresh()->isSuspended());
        }

        // Avec un autre admin actif, c'est permis.
        $other = User::factory()->admin()->create();
        $this->actingAs($this->admin)->patch("/admin/users/{$other->id}/suspension", ['suspended' => true])->assertSessionHas('success');
        $this->assertTrue($other->refresh()->isSuspended());
        $this->actingAs($this->admin)->patch("/admin/users/{$other->id}/role", ['role' => 'user'])->assertSessionHas('success');
        $this->assertSame(UserRole::USER, $other->refresh()->role);
    }

    public function test_a_suspension_can_be_lifted_and_the_flag_is_validated(): void
    {
        $user = User::factory()->suspended()->create();

        $this->actingAs($this->admin)->patch("/admin/users/{$user->id}/suspension", ['suspended' => false])->assertSessionHas('success');
        $this->assertFalse($user->refresh()->isSuspended());

        $this->actingAs($this->admin)->patch("/admin/users/{$user->id}/suspension", ['suspended' => 'peut-etre'])
            ->assertSessionHasErrors('suspended');
    }

    public function test_all_orders_are_listed_and_filterable_without_any_code(): void
    {
        $buyer = User::factory()->create(['name' => 'Bob Buyer']);
        $key = GamesKeys::factory()->sold()->create();
        $paid = $this->paidOrder([[$key, 12]], now(), $buyer);
        $this->pendingOrder([[GamesKeys::factory()->reserved()->create(), 5]]);

        $response = $this->actingAs($this->admin)->get('/admin/orders?status=paid')->assertOk();

        $props = $this->props($response);
        $this->assertSame([$paid->id], array_column($props['orders']['data'], 'id'));
        $this->assertSame('Bob Buyer', $props['orders']['data'][0]['buyer_name']);
        $this->assertNoKeyCodeIn($response, $key);
    }

    public function test_offers_are_searchable_without_any_code_and_tell_if_they_can_change(): void
    {
        $seller = User::factory()->seller()->create(['name' => 'Sam Seller']);
        $wanted = GamesKeys::factory()->forSeller($seller)->create([
            'game_id' => Games::factory()->create(['name' => 'Stardew Valley'])->id,
            'price' => 11.5,
        ]);
        $stock = GamesKeys::factory()->create(['game_id' => Games::factory()->create(['name' => 'Tom_Clancy'])->id]);
        $sold = GamesKeys::factory()->sold()->create();
        $attached = GamesKeys::factory()->create();
        $this->pendingOrder([[$attached, 5]]);

        $response = $this->actingAs($this->admin)->get('/admin/keys?search=stardew')->assertOk();
        $props = $this->props($response);
        $this->assertSame([$wanted->id], array_column($props['keys']['data'], 'id'));
        $this->assertSame('Sam Seller', $props['keys']['data'][0]['seller_name']);
        $this->assertNoKeyCodeIn($response, $wanted);

        $literal = $this->props($this->actingAs($this->admin)->get('/admin/keys?search=_'))['keys'];
        $this->assertSame([$stock->id], array_column($literal['data'], 'id'));

        $all = $this->actingAs($this->admin)->get('/admin/keys');
        $keys = collect($this->props($all)['keys']['data'])->keyBy('id');
        $this->assertSame('ggdeals', $keys[$stock->id]['seller_name']);
        $this->assertTrue($keys[$stock->id]['can_change']);
        $this->assertFalse($keys[$sold->id]['can_change']);
        $this->assertFalse($keys[$attached->id]['can_change']);
        $this->assertNoKeyCodeIn($all, $wanted, $stock);

        $own = GamesKeys::factory()->forSeller($this->admin)->create();
        $this->assertNoKeyCodeIn($this->actingAs($this->admin)->get('/seller/keys'), $own);
    }

    public function test_only_an_available_offer_can_be_withdrawn(): void
    {
        $key = GamesKeys::factory()->forSeller(User::factory()->seller()->create())->create();
        $this->actingAs($this->admin)->delete("/admin/keys/{$key->id}")->assertSessionHas('success');
        $this->assertModelMissing($key);

        foreach ([GamesKeys::factory()->sold()->create(), GamesKeys::factory()->reserved()->create()] as $locked) {
            $this->actingAs($this->admin)->delete("/admin/keys/{$locked->id}")->assertSessionHas('error');
            $this->assertModelExists($locked);
        }
    }
}
