<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Exceptions\AccountActionRefused;
use App\Models\GamesKeys;
use App\Models\PaymentCheckout;
use App\Models\User;
use App\Services\PaymentCheckoutService;
use App\Services\UserAccountService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Support\BuildsSales;
use Tests\TestCase;

class AccountClosureTest extends TestCase
{
    use BuildsSales, RefreshDatabase;

    public function test_a_buyer_with_an_order_is_anonymized_and_the_order_kept(): void
    {
        $buyer = User::factory()->create([
            'name' => 'Jean Dupont',
            'firstname' => 'Jean',
            'lastname' => 'Dupont',
            'email' => 'jean@example.test',
            'remember_token' => 'token',
        ]);
        $order = $this->paidOrder([[GamesKeys::factory()->sold()->create(), 5]], now(), $buyer);
        DB::table('password_reset_tokens')->insert(['email' => 'jean@example.test', 'token' => 'x']);
        DB::table('sessions')->insert(['id' => 'autre-appareil', 'user_id' => $buyer->id, 'payload' => '', 'last_activity' => time()]);

        $this->actingAs($buyer)
            ->delete('/profile', ['password' => 'password'])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/');

        $this->assertGuest();

        $buyer = User::query()->findOrFail($buyer->id);
        $this->assertSame('Utilisateur supprimé', $buyer->name);
        $this->assertSame('', $buyer->firstname);
        $this->assertMatchesRegularExpression("/^deleted-{$buyer->id}-[a-z0-9]{24}@anonymized\.invalid$/", $buyer->email);
        $this->assertFalse(Hash::check('password', $buyer->password));
        $this->assertNull($buyer->remember_token);
        $this->assertNotNull($buyer->anonymized_at);
        $this->assertModelExists($order);
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => 'jean@example.test']);
        $this->assertDatabaseMissing('sessions', ['id' => 'autre-appareil']);

        Auth::forgetGuards();
        $this->post('/login', ['email' => 'jean@example.test', 'password' => 'password'])->assertSessionHasErrors('email');

        // Une session encore vivante d'un compte anonymisé est fermée.
        $this->actingAs($buyer)->get('/profile')
            ->assertRedirect('/login')
            ->assertSessionHas('error', 'Ce compte a été supprimé.');
        $this->assertGuest();
    }

    public function test_a_seller_with_history_is_anonymized_and_one_without_is_deleted(): void
    {
        $seller = User::factory()->seller()->create();
        $sold = GamesKeys::factory()->sold()->forSeller($seller)->create();
        $available = GamesKeys::factory()->forSeller($seller)->create();
        $order = $this->paidOrder([[$sold, 25]]);

        $this->actingAs($seller)->delete('/profile', ['password' => 'password']);

        $seller = User::query()->findOrFail($seller->id);
        $this->assertNotNull($seller->anonymized_at);
        $this->assertSame(UserRole::USER, $seller->role);
        $this->assertModelExists($sold);
        $this->assertModelExists($order);
        $this->assertModelMissing($available);

        // Une clé dans une commande en attente compte aussi comme historique.
        $pendingSeller = User::factory()->seller()->create();
        $reserved = GamesKeys::factory()->reserved()->forSeller($pendingSeller)->create();
        $pending = $this->pendingOrder([[$reserved, 25]]);
        $this->actingAs($pendingSeller)->delete('/profile', ['password' => 'password']);
        $this->assertNotNull(User::query()->findOrFail($pendingSeller->id)->anonymized_at);
        $this->assertDatabaseHas('products_orders', ['order_id' => $pending->id, 'game_key_id' => $reserved->id]);

        $clean = User::factory()->seller()->create();
        $key = GamesKeys::factory()->forSeller($clean)->create();
        $this->actingAs($clean)->delete('/profile', ['password' => 'password']);
        $this->assertNull(User::query()->find($clean->id));
        $this->assertModelMissing($key);
    }

    public function test_the_last_active_admin_cannot_close_their_account(): void
    {
        $admin = User::factory()->admin()->create();
        User::factory()->admin()->suspended()->create();

        $this->actingAs($admin)
            ->from('/profile')
            ->delete('/profile', ['password' => 'password'])
            ->assertRedirect('/profile')
            ->assertSessionHas('error');

        $this->assertAuthenticatedAs($admin);
        $this->assertNull($admin->fresh()->anonymized_at);

        // Avec un autre admin actif, la fermeture passe.
        $other = User::factory()->admin()->create();
        $this->actingAs($admin)->delete('/profile', ['password' => 'password'])->assertRedirect('/');
        $this->assertNull($admin->fresh());

        // Un admin anonymisé ne compte plus comme admin.
        $anonymized = User::factory()->admin()->create();
        $this->paidOrder([[GamesKeys::factory()->sold()->create(), 5]], now(), $anonymized);
        $this->actingAs($anonymized)->delete('/profile', ['password' => 'password']);
        $this->assertFalse(User::query()->findOrFail($anonymized->id)->isAdmin());

        Auth::forgetGuards();
        $this->expectException(AccountActionRefused::class);
        app(UserAccountService::class)->changeRole($anonymized, $other, UserRole::USER);
    }

    public function test_a_key_freed_by_an_abandoned_checkout_can_be_withdrawn_and_the_seller_can_close(): void
    {
        $seller = User::factory()->seller()->create();
        $withdrawn = GamesKeys::factory()->forSeller($seller)->create(['price' => 10]);
        $kept = GamesKeys::factory()->forSeller($seller)->create(['price' => 10]);
        $buyer = User::factory()->create();

        foreach ([$withdrawn, $kept] as $key) {
            $checkout = PaymentCheckout::query()->create([
                'user_id' => $buyer->id, 'total_price' => 10, 'service_fee' => 0, 'status' => 'pending',
                'expires_at' => now()->addHour(), 'withdrawal_waived_at' => now(), 'withdrawal_waiver_version' => '1',
            ]);
            $key->update(['status' => 'reserved']);
            $checkout->items()->create(['game_key_id' => $key->id, 'unit_price' => 10]);
            app(PaymentCheckoutService::class)->release($checkout, 'expired');
        }

        $this->actingAs($seller)->delete("/seller/keys/{$withdrawn->id}")->assertSessionHas('success');
        $this->assertModelMissing($withdrawn);

        $this->actingAs($seller)->delete('/profile', ['password' => 'password'])->assertSessionHasNoErrors();
        $this->assertModelMissing($kept);
    }
}
