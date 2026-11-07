<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Exceptions\AccountActionRefused;
use App\Models\GamesKeys;
use App\Models\User;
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

        $this->actingAs($buyer)
            ->delete('/profile', ['password' => 'password'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Votre compte a été supprimé.')
            ->assertRedirect('/');

        $this->assertGuest();

        $buyer = User::query()->findOrFail($buyer->id);
        $this->assertSame('Utilisateur supprimé', $buyer->name);
        $this->assertSame('', $buyer->firstname);
        $this->assertSame('', $buyer->lastname);
        $this->assertMatchesRegularExpression("/^deleted-{$buyer->id}-[a-z0-9]{24}@anonymized\.invalid$/", $buyer->email);
        $this->assertFalse(Hash::check('password', $buyer->password));
        $this->assertNull($buyer->remember_token);
        $this->assertNotNull($buyer->anonymized_at);
        $this->assertModelExists($order);
        $this->assertDatabaseCount('products_orders', 1);
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => 'jean@example.test']);
    }

    public function test_a_seller_with_a_sale_keeps_the_sale_and_loses_available_keys(): void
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
        $this->assertSame($seller->id, $sold->fresh()->user_id);
    }

    public function test_a_key_in_the_pending_order_of_a_buyer_counts_as_history(): void
    {
        $seller = User::factory()->seller()->create();
        $key = GamesKeys::factory()->reserved()->forSeller($seller)->create();
        $order = $this->pendingOrder([[$key, 25]]);

        $this->actingAs($seller)->delete('/profile', ['password' => 'password']);

        $this->assertNotNull(User::query()->findOrFail($seller->id)->anonymized_at);
        $this->assertDatabaseHas('products_orders', ['order_id' => $order->id, 'game_key_id' => $key->id]);
    }

    public function test_a_seller_without_sale_is_really_deleted(): void
    {
        $seller = User::factory()->seller()->create();
        $key = GamesKeys::factory()->forSeller($seller)->create();

        $this->actingAs($seller)->delete('/profile', ['password' => 'password']);

        $this->assertNull(User::query()->find($seller->id));
        $this->assertModelMissing($key);
    }

    public function test_the_anonymized_account_can_no_longer_log_in(): void
    {
        $buyer = User::factory()->create(['email' => 'jean@example.test']);
        $this->paidOrder([[GamesKeys::factory()->sold()->create(), 5]], now(), $buyer);

        $this->actingAs($buyer)->delete('/profile', ['password' => 'password']);
        Auth::forgetGuards();

        $this->post('/login', ['email' => 'jean@example.test', 'password' => 'password'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_other_sessions_of_the_account_are_closed(): void
    {
        $buyer = User::factory()->create();
        $this->paidOrder([[GamesKeys::factory()->sold()->create(), 5]], now(), $buyer);
        DB::table('sessions')->insert([
            'id' => 'autre-appareil',
            'user_id' => $buyer->id,
            'payload' => '',
            'last_activity' => time(),
        ]);

        $this->actingAs($buyer)->delete('/profile', ['password' => 'password']);

        $this->assertDatabaseMissing('sessions', ['id' => 'autre-appareil']);
    }

    public function test_an_anonymized_session_still_alive_is_closed(): void
    {
        $ghost = User::factory()->create(['anonymized_at' => now()]);

        $this->actingAs($ghost)
            ->get('/profile')
            ->assertRedirect('/login')
            ->assertSessionHas('error', 'Ce compte a été supprimé.');

        $this->assertGuest();
    }

    public function test_the_last_admin_cannot_close_their_account(): void
    {
        $admin = User::factory()->admin()->create();
        User::factory()->admin()->suspended()->create();

        $this->actingAs($admin)
            ->from('/profile')
            ->delete('/profile', ['password' => 'password'])
            ->assertRedirect('/profile')
            ->assertSessionHas('error');

        $this->assertAuthenticatedAs($admin);
        $this->assertNotNull($admin->fresh());
        $this->assertNull($admin->fresh()->anonymized_at);
    }

    public function test_an_admin_can_close_their_account_when_another_is_active(): void
    {
        $admin = User::factory()->admin()->create();
        User::factory()->admin()->create();

        $this->actingAs($admin)->delete('/profile', ['password' => 'password'])->assertRedirect('/');

        $this->assertNull($admin->fresh());
    }

    public function test_an_anonymized_admin_stops_counting_as_admin(): void
    {
        $admin = User::factory()->admin()->create();
        $last = User::factory()->admin()->create();
        $this->paidOrder([[GamesKeys::factory()->sold()->create(), 5]], now(), $admin);

        $this->actingAs($admin)->delete('/profile', ['password' => 'password']);

        $this->assertFalse(User::query()->findOrFail($admin->id)->isAdmin());

        Auth::forgetGuards();

        $this->expectException(AccountActionRefused::class);

        app(UserAccountService::class)->changeRole($admin, $last, UserRole::USER);
    }
}
