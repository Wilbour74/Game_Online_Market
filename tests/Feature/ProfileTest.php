<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_information_can_be_updated_but_not_the_role(): void
    {
        $user = User::factory()->create(['email' => 'ancienne@example.test']);
        Password::broker()->createToken($user);
        $this->actingAs($user)->get('/profile')->assertOk();

        // Même adresse : le rôle ne bouge pas, le jeton de réinitialisation reste.
        $this->actingAs($user)
            ->patch('/profile', ['firstname' => 'Test', 'lastname' => 'User', 'email' => $user->email, 'role' => 'admin'])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');
        $user->refresh();
        $this->assertSame('user', $user->role->value);
        $this->assertNotNull($user->email_verified_at);
        $this->assertDatabaseHas('password_reset_tokens', ['email' => 'ancienne@example.test']);

        // Nouvelle adresse : à revérifier, jetons de l'ancienne purgés.
        $this->actingAs($user)
            ->patch('/profile', ['firstname' => 'Test', 'lastname' => 'User', 'email' => 'test@example.com'])
            ->assertSessionHas('success');
        $user->refresh();
        $this->assertSame('Test User', $user->name);
        $this->assertSame('test@example.com', $user->email);
        $this->assertNull($user->email_verified_at);
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => 'ancienne@example.test']);

        $this->actingAs($user)
            ->patch('/profile', ['email' => $user->email])
            ->assertSessionHasErrors(['firstname', 'lastname']);

        // Les noms doivent tenir dans la colonne du nom complet.
        $this->actingAs($user)
            ->patch('/profile', ['firstname' => str_repeat('a', 128), 'lastname' => 'B', 'email' => $user->email])
            ->assertSessionHasErrors('firstname');
        $longest = str_repeat('a', 127);
        $this->actingAs($user)
            ->patch('/profile', ['firstname' => $longest, 'lastname' => $longest, 'email' => $user->email])
            ->assertSessionHasNoErrors();
        $this->assertSame(255, mb_strlen($user->fresh()->name));

        // Suppression : refusée avec un mauvais mot de passe.
        $this->actingAs($user)
            ->from('/profile')
            ->delete('/profile', ['password' => 'wrong-password'])
            ->assertSessionHasErrors('password')
            ->assertRedirect('/profile');
        $this->assertNotNull($user->fresh());
    }
}
