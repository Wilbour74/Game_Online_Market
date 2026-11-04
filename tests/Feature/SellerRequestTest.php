<?php

namespace Tests\Feature;

use App\Enums\SellerStatus;
use App\Enums\UserRole;
use App\Exceptions\AccountActionRefused;
use App\Models\User;
use App\Services\UserAccountService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SellerRequestTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_buyer_can_ask_to_become_seller_without_changing_role(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->from('/profile')
            ->post('/profile/seller-request')
            ->assertRedirect('/profile')
            ->assertSessionHas('success');

        $user->refresh();
        $this->assertSame(SellerStatus::PENDING, $user->seller_status);
        $this->assertNotNull($user->seller_requested_at);
        $this->assertSame(UserRole::USER, $user->role);
    }

    public function test_a_pending_request_cannot_be_sent_twice(): void
    {
        $user = User::factory()->create(['seller_status' => SellerStatus::PENDING]);

        $this->actingAs($user)->post('/profile/seller-request')->assertSessionHas('error');
    }

    public function test_an_admin_approval_gives_the_seller_role(): void
    {
        $user = User::factory()->create(['seller_status' => SellerStatus::PENDING]);

        $this->actingAs(User::factory()->admin()->create())
            ->patch("/admin/users/{$user->id}/seller-request", ['decision' => 'approved'])
            ->assertSessionHas('success');

        $user->refresh();
        $this->assertSame(UserRole::SELLER, $user->role);
        $this->assertSame(SellerStatus::APPROVED, $user->seller_status);
        $this->actingAs($user)->get('/seller/keys')->assertOk();
    }

    public function test_a_rejection_keeps_the_user_role(): void
    {
        $user = User::factory()->create(['seller_status' => SellerStatus::PENDING]);

        $this->actingAs(User::factory()->admin()->create())
            ->patch("/admin/users/{$user->id}/seller-request", ['decision' => 'rejected']);

        $user->refresh();
        $this->assertSame(UserRole::USER, $user->role);
        $this->assertSame(SellerStatus::REJECTED, $user->seller_status);
    }

    public function test_a_decision_rereads_the_request_under_lock(): void
    {
        $user = User::factory()->create(['seller_status' => SellerStatus::PENDING]);
        $stale = User::query()->findOrFail($user->id);

        app(UserAccountService::class)->reviewSellerRequest($user, SellerStatus::REJECTED);

        try {
            app(UserAccountService::class)->reviewSellerRequest($stale, SellerStatus::APPROVED);
            $this->fail('La seconde décision aurait dû être refusée.');
        } catch (AccountActionRefused) {
            $user->refresh();
            $this->assertSame(UserRole::USER, $user->role);
            $this->assertSame(SellerStatus::REJECTED, $user->seller_status);
        }
    }

    public function test_the_decision_is_validated_and_needs_a_pending_request(): void
    {
        $admin = User::factory()->admin()->create();
        $pending = User::factory()->create(['seller_status' => SellerStatus::PENDING]);
        $plain = User::factory()->create();

        $this->actingAs($admin)
            ->patch("/admin/users/{$pending->id}/seller-request", ['decision' => 'pending'])
            ->assertSessionHasErrors('decision');

        $this->actingAs($admin)
            ->patch("/admin/users/{$plain->id}/seller-request", ['decision' => 'approved'])
            ->assertSessionHas('error');

        $this->assertSame(UserRole::USER, $plain->refresh()->role);
    }
}
