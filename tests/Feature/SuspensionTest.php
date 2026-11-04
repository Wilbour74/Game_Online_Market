<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class SuspensionTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_suspended_account_cannot_log_in(): void
    {
        $user = User::factory()->suspended()->create();

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertSessionHasErrors(['email' => 'Ce compte est suspendu.']);

        $this->assertGuest();
    }

    public function test_a_wrong_password_does_not_reveal_the_suspension(): void
    {
        $user = User::factory()->suspended()->create();

        $response = $this->post('/login', ['email' => $user->email, 'password' => 'wrong']);

        $response->assertSessionHasErrors(['email' => trans('auth.failed')]);
    }

    public function test_a_real_session_is_closed_when_the_account_gets_suspended(): void
    {
        $user = User::factory()->create();

        $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        $this->get('/profile')->assertOk();

        $user->forceFill(['suspended_at' => now()])->save();
        Auth::forgetGuards();

        $this->get('/profile')
            ->assertRedirect('/login')
            ->assertSessionHas('error', 'Votre compte est suspendu.');

        Auth::forgetGuards();

        $this->assertGuest();
        $this->get('/profile')->assertRedirect('/login');
    }

    public function test_the_redirection_of_a_write_request_is_a_303(): void
    {
        $user = User::factory()->suspended()->create();

        $this->actingAs($user)
            ->patch('/profile', ['firstname' => 'X', 'lastname' => 'Y', 'email' => $user->email])
            ->assertStatus(303)
            ->assertRedirect('/login');

        $this->assertNotSame('X', $user->fresh()->firstname);
    }

    public function test_a_suspended_seller_loses_the_json_route_too(): void
    {
        $user = User::factory()->seller()->suspended()->create();

        $this->actingAs($user)->getJson('/seller/games/search?q=a')->assertUnauthorized();

        $this->assertGuest();
    }
}
