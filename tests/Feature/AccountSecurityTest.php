<?php

namespace Tests\Feature;

use App\Http\Requests\Auth\LoginRequest;
use App\Models\GamesKeys;
use App\Models\User;
use App\Services\UserAccountService;
use Illuminate\Auth\Notifications\ResetPassword;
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

    public function test_the_anonymization_domain_is_refused_at_registration_and_on_the_profile(): void
    {
        $this->post('/register', $this->registration(['email' => 'deleted-1@mail.anonymized.invalid']))->assertSessionHasErrors('email');
        $this->assertGuest();

        $user = User::factory()->create();
        $this->actingAs($user)
            ->patch('/profile', ['firstname' => 'A', 'lastname' => 'B', 'email' => 'x@anonymized.invalid'])
            ->assertSessionHasErrors('email');
        $this->assertNotSame('x@anonymized.invalid', $user->fresh()->email);
    }

    public function test_anonymization_cannot_be_blocked_and_leaves_no_reset_token_nor_login(): void
    {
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
    }

    public function test_a_deleted_account_is_not_recreated_by_the_logout_and_its_reset_tokens_go(): void
    {
        $user = User::factory()->create(['remember_token' => 'jeton']);
        Password::broker()->createToken($user);

        $this->actingAs($user)->delete('/profile', ['password' => 'password'])->assertRedirect('/');

        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['id' => $user->id]);
        $this->assertDatabaseCount('password_reset_tokens', 0);
    }

    public function test_the_user_stays_logged_in_when_closing_the_account_fails(): void
    {
        $user = User::factory()->create();
        $this->mock(UserAccountService::class)->shouldReceive('close')->andThrow(new RuntimeException('panne'));

        $this->actingAs($user)->delete('/profile', ['password' => 'password'])->assertServerError();

        $this->assertAuthenticatedAs($user);
    }

    public function test_reset_tokens_of_the_old_address_are_purged_only_when_the_email_changes(): void
    {
        $user = User::factory()->create(['email' => 'ancienne@example.test']);
        Password::broker()->createToken($user);

        $this->actingAs($user)->patch('/profile', ['firstname' => 'A', 'lastname' => 'B', 'email' => $user->email]);
        $this->assertDatabaseHas('password_reset_tokens', ['email' => 'ancienne@example.test']);

        $this->actingAs($user)->patch('/profile', ['firstname' => 'A', 'lastname' => 'B', 'email' => 'nouvelle@example.test']);
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => 'ancienne@example.test']);
    }

    public function test_the_reset_link_answer_reveals_nothing(): void
    {
        Notification::fake();
        $active = User::factory()->create();
        $suspended = User::factory()->suspended()->create();
        $anonymized = User::factory()->create(['anonymized_at' => now()]);

        $answers = collect([$active->email, $suspended->email, $anonymized->email, 'inconnu@example.test'])
            ->map(function (string $email): array {
                $response = $this->from('/forgot-password')->post('/forgot-password', ['email' => $email]);
                $response->assertRedirect('/forgot-password')->assertSessionHasNoErrors();

                return [$response->getStatusCode(), session('status')];
            });

        $this->assertCount(1, $answers->unique());
        Notification::assertSentTo($active, ResetPassword::class);
        Notification::assertNotSentTo($suspended, ResetPassword::class);
        Notification::assertNotSentTo($anonymized, ResetPassword::class);
    }

    public function test_changing_the_password_closes_the_other_sessions_but_not_the_current_one(): void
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
    }

    public function test_a_write_from_a_stale_or_missing_session_gets_a_303_and_a_message(): void
    {
        $this->patch('/profile')
            ->assertStatus(303)
            ->assertRedirect('/login')
            ->assertSessionHas('error', 'Ta session a expiré. Reconnecte-toi.');

        $this->get('/profile')->assertStatus(302)->assertRedirect('/login')->assertSessionMissing('error');

        $user = User::factory()->create();
        $this->actingAs($user)->get('/profile')->assertOk();
        $user->forceFill(['password' => Hash::make('change-ailleurs')])->save();
        Auth::forgetGuards();

        $this->actingAs($user->fresh())
            ->patch('/profile', ['firstname' => 'X', 'lastname' => 'Y', 'email' => $user->email])
            ->assertStatus(303)
            ->assertRedirect('/login');
        $this->assertNotSame('X', $user->fresh()->firstname);
    }

    public function test_the_names_must_fit_in_the_full_name_column(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->patch('/profile', ['firstname' => str_repeat('a', 128), 'lastname' => 'B', 'email' => $user->email])
            ->assertSessionHasErrors('firstname');

        $longest = str_repeat('a', 127);
        $this->actingAs($user)
            ->patch('/profile', ['firstname' => $longest, 'lastname' => $longest, 'email' => $user->email])
            ->assertSessionHasNoErrors();
        $this->assertSame(255, mb_strlen($user->fresh()->name));
    }

    public function test_the_login_is_throttled_without_keeping_the_identity(): void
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
    }
}
