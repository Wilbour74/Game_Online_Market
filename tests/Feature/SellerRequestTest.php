<?php

namespace Tests\Feature;

use App\Enums\SellerStatus;
use App\Enums\UserRole;
use App\Exceptions\AccountActionRefused;
use App\Models\User;
use App\Services\UserAccountService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Décision de l'admin sur une demande vendeur. Le parcours en 4 étapes qui la
 * dépose est testé dans SellerOnboardingTest.
 */
class SellerRequestTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_buyer_without_a_dossier_cannot_send_a_request(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post('/profile/seller-request', ['legal_keys' => '1', 'seller_terms' => '1'])
            ->assertRedirect('/profile/seller-request?etape=1')
            ->assertSessionHas('error');

        $this->assertNull($user->refresh()->seller_status);
    }

    public function test_a_pending_request_cannot_be_sent_twice(): void
    {
        $user = User::factory()->pendingSeller()->create();

        $this->actingAs($user)
            ->post('/profile/seller-request', ['legal_keys' => '1', 'seller_terms' => '1'])
            ->assertSessionHas('error');
    }

    public function test_an_admin_approval_gives_the_seller_role(): void
    {
        $user = User::factory()->pendingSeller()->create();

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
        $user = User::factory()->pendingSeller()->create();

        $this->actingAs(User::factory()->admin()->create())
            ->patch("/admin/users/{$user->id}/seller-request", ['decision' => 'rejected', 'reason' => 'Dossier incomplet.']);

        $user->refresh();
        $this->assertSame(UserRole::USER, $user->role);
        $this->assertSame(SellerStatus::REJECTED, $user->seller_status);
    }

    public function test_a_decision_rereads_the_request_under_lock(): void
    {
        $user = User::factory()->pendingSeller()->create();
        $stale = User::query()->findOrFail($user->id);

        app(UserAccountService::class)->reviewSellerRequest($user, SellerStatus::REJECTED, 'Dossier incomplet.');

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
        $pending = User::factory()->pendingSeller()->create();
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
