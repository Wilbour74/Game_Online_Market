<?php

namespace Tests\Feature;

use App\Http\Requests\Auth\LoginRequest;
use App\Models\GamesKeys;
use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use App\Services\UserAccountService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use RuntimeException;
use Tests\Support\BuildsSales;
use Tests\TestCase;

class AccountSecurityTest extends TestCase
{
    use BuildsSales, RefreshDatabase;

    private function registration(array $overrides = []): array
    {
        return [
            'firstname' => 'Ada',
            'lastname' => 'Test',
            'email' => 'ada@example.test',
            'password' => 'password',
            'password_confirmation' => 'password',
            ...$overrides,
        ];
    }

    public function test_closing_an_account_cannot_be_blocked_and_leaves_no_reset_token_nor_login(): void
    {
        // Le domaine d'anonymisation est refusé à l'inscription et sur le profil.
        $this->post('/register', $this->registration(['email' => 'deleted-1@mail.anonymized.invalid']))->assertSessionHasErrors('email');
        $this->assertGuest();
        $user = User::factory()->create();
        $this->actingAs($user)
            ->patch('/profile', ['firstname' => 'A', 'lastname' => 'B', 'email' => 'x@anonymized.invalid'])
            ->assertSessionHasErrors('email');
        $this->assertNotSame('x@anonymized.invalid', $user->fresh()->email);

        // Un compte déjà pris à l'adresse d'anonymisation ne bloque pas la fermeture.
        $victim = User::factory()->create();
        $this->pendingOrder([[GamesKeys::factory()->reserved()->create(), 5]], $victim);
        User::factory()->create(['email' => "deleted-{$victim->id}@anonymized.invalid"]);
        Password::broker()->createToken($victim);

        $this->actingAs($victim)->delete('/profile', ['password' => 'password'])->assertRedirect('/');

        $this->assertGuest();
        $anonymized = User::query()->findOrFail($victim->id);
        $this->assertNotNull($anonymized->anonymized_at);
        $this->assertNotSame("deleted-{$victim->id}@anonymized.invalid", $anonymized->email);
        $this->assertDatabaseCount('password_reset_tokens', 0);

        Auth::forgetGuards();
        $this->post('/login', ['email' => $anonymized->email, 'password' => 'password'])->assertSessionHasErrors('email');

        // Un compte sans historique est supprimé, sans être recréé par la déconnexion.
        $deleted = User::factory()->create(['remember_token' => 'jeton']);
        Password::broker()->createToken($deleted);
        $this->actingAs($deleted)->delete('/profile', ['password' => 'password'])->assertRedirect('/');
        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['id' => $deleted->id]);
        $this->assertDatabaseCount('password_reset_tokens', 0);

        // Si la fermeture échoue, l'utilisateur reste connecté.
        $stays = User::factory()->create();
        $this->mock(UserAccountService::class)->shouldReceive('close')->andThrow(new RuntimeException('panne'));
        $this->actingAs($stays)->delete('/profile', ['password' => 'password'])->assertServerError();
        $this->assertAuthenticatedAs($stays);
    }

    public function test_the_login_is_throttled_and_the_reset_link_answer_reveals_nothing(): void
    {
        $request = LoginRequest::create('/login', 'POST', ['email' => 'Alice@Example.test'], server: ['REMOTE_ADDR' => '203.0.113.9']);
        $this->assertStringNotContainsStringIgnoringCase('alice', $request->throttleKey());
        $this->assertStringNotContainsString('203.0.113.9', $request->throttleKey());

        $user = User::factory()->create();
        foreach (range(1, 5) as $attempt) {
            $this->post('/login', ['email' => $user->email, 'password' => 'faux'])->assertSessionHasErrors('email');
            $this->assertNull(session('_old_input.email'));
        }

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertStringStartsWith('Trop de tentatives de connexion.', session('errors')->first('email'));
        $this->assertGuest();

        $this->post('/register', $this->registration(['password_confirmation' => 'different']))->assertSessionHasErrors('password');
        $this->assertNull(session('_old_input.email'));
        $this->assertNull(session('_old_input.firstname'));

        Notification::fake();
        $suspended = User::factory()->suspended()->create();
        $anonymized = User::factory()->create(['anonymized_at' => now()]);
        $active = User::factory()->create();

        $answers = collect([$active->email, $suspended->email, $anonymized->email, 'inconnu@example.test'])
            ->map(function (string $email): array {
                $response = $this->from('/forgot-password')->post('/forgot-password', ['email' => $email]);
                $response->assertRedirect('/forgot-password')->assertSessionHasNoErrors();

                return [$response->getStatusCode(), session('status')];
            });

        $this->assertCount(1, $answers->unique());
        Notification::assertSentTo($active, ResetPasswordNotification::class);
        Notification::assertNotSentTo($suspended, ResetPasswordNotification::class);
        Notification::assertNotSentTo($anonymized, ResetPasswordNotification::class);
    }

    public function test_a_password_change_or_a_stale_session_closes_the_other_sessions(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get('/profile')->assertOk();
        $otherDevice = session('password_hash_web');

        $this->from('/profile')->put('/password', [
            'current_password' => 'password',
            'password' => 'nouveau-mot-de-passe',
            'password_confirmation' => 'nouveau-mot-de-passe',
        ])->assertSessionHasNoErrors();

        $this->get('/profile')->assertOk();
        $this->assertTrue(Hash::check('nouveau-mot-de-passe', $user->fresh()->password));

        session(['password_hash_web' => $otherDevice]);
        $this->get('/profile')->assertRedirect('/login');

        // Une écriture depuis une session absente ou périmée reçoit un 303 et un message.
        Auth::forgetGuards();
        $this->patch('/profile')
            ->assertStatus(303)
            ->assertRedirect('/login')
            ->assertSessionHas('error', 'Ta session a expiré. Reconnecte-toi.');

        $this->get('/profile')->assertStatus(302)->assertRedirect('/login')->assertSessionMissing('error');

        $other = User::factory()->create();
        $this->actingAs($other)->get('/profile')->assertOk();
        $other->forceFill(['password' => Hash::make('change-ailleurs')])->save();
        Auth::forgetGuards();

        $this->actingAs($other->fresh())
            ->patch('/profile', ['firstname' => 'X', 'lastname' => 'Y', 'email' => $other->email])
            ->assertStatus(303)
            ->assertRedirect('/login');
        $this->assertNotSame('X', $other->fresh()->firstname);
    }
}
