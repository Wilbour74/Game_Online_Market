<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class SuspensionTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_suspended_account_cannot_log_in_and_a_wrong_password_does_not_reveal_it(): void
    {
        $user = User::factory()->suspended()->create();

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertSessionHasErrors(['email' => 'Ce compte est suspendu.']);
        $this->assertGuest();

        $this->post('/login', ['email' => $user->email, 'password' => 'wrong'])
            ->assertSessionHasErrors(['email' => trans('auth.failed')]);
    }

    public function test_a_live_session_is_closed_when_the_account_gets_suspended(): void
    {
        $user = User::factory()->create();

        $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        $this->get('/profile')->assertOk();

        $user->forceFill(['suspended_at' => now()])->save();
        Auth::forgetGuards();

        $this->get('/profile')
            ->assertRedirect('/login')
            ->assertSessionHas('error', 'Ton compte est suspendu.');
        Auth::forgetGuards();
        $this->assertGuest();

        $this->actingAs($user->fresh())
            ->patch('/profile', ['firstname' => 'X', 'lastname' => 'Y', 'email' => $user->email])
            ->assertStatus(303)
            ->assertRedirect('/login');
        $this->assertNotSame('X', $user->fresh()->firstname);

        $seller = User::factory()->seller()->suspended()->create();
        $this->actingAs($seller)->getJson('/seller/games/search?q=a')->assertUnauthorized();
    }
}
