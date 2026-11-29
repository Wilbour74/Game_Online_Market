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

    public function test_a_request_needs_a_dossier_and_cannot_be_sent_twice(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)
            ->post('/profile/seller-request', ['legal_keys' => '1', 'seller_terms' => '1'])
            ->assertRedirect('/profile/seller-request?etape=1')
            ->assertSessionHas('error');
        $this->assertNull($user->refresh()->seller_status);

        $pending = User::factory()->pendingSeller()->create();
        $this->actingAs($pending)
            ->post('/profile/seller-request', ['legal_keys' => '1', 'seller_terms' => '1'])
            ->assertSessionHas('error');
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

    public function test_the_decision_needs_a_pending_request(): void
    {
        $admin = User::factory()->admin()->create();
        $plain = User::factory()->create();

        $this->actingAs($admin)
            ->patch("/admin/users/{$plain->id}/seller-request", ['decision' => 'approved'])
            ->assertSessionHas('error');

        $this->assertSame(UserRole::USER, $plain->refresh()->role);
    }
}
