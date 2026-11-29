<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_information_can_be_updated_but_not_the_role(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get('/profile')->assertOk();

        $this->actingAs($user)
            ->patch('/profile', ['firstname' => 'Test', 'lastname' => 'User', 'email' => $user->email, 'role' => 'admin'])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');
        $user->refresh();
        $this->assertSame('user', $user->role->value);
        $this->assertNotNull($user->email_verified_at);

        $this->actingAs($user)
            ->patch('/profile', ['firstname' => 'Test', 'lastname' => 'User', 'email' => 'test@example.com'])
            ->assertSessionHas('success');
        $user->refresh();
        $this->assertSame('Test User', $user->name);
        $this->assertSame('test@example.com', $user->email);
        $this->assertNull($user->email_verified_at);

        $this->actingAs($user)
            ->patch('/profile', ['email' => $user->email])
            ->assertSessionHasErrors(['firstname', 'lastname']);
    }

    public function test_user_can_delete_their_account_with_the_right_password(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->from('/profile')
            ->delete('/profile', ['password' => 'wrong-password'])
            ->assertSessionHasErrors('password')
            ->assertRedirect('/profile');
        $this->assertNotNull($user->fresh());

        $this->actingAs($user)->delete('/profile', ['password' => 'password'])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/');

        $this->assertGuest();
        $this->assertNull($user->fresh());
    }
}
