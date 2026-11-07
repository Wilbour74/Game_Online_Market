<?php

namespace Tests\Feature;

use App\Http\Requests\Auth\LoginRequest;
use App\Models\GamesKeys;
use App\Models\User;
use App\Services\UserAccountService;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use PHPUnit\Framework\Attributes\DataProvider;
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

    /**
     * @return array<string, array{0: string}>
     */
    public static function reservedEmails(): array
    {
        return [
            'domaine exact' => ['deleted-1@anonymized.invalid'],
            'adresse quelconque' => ['nimporte@anonymized.invalid'],
            'sous-domaine' => ['deleted-1@mail.anonymized.invalid'],
        ];
    }

    #[DataProvider('reservedEmails')]
    public function test_the_anonymization_domain_is_refused_at_registration(string $email): void
    {
        $this->post('/register', $this->registration(['email' => $email]))->assertSessionHasErrors('email');

        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => $email]);
    }

    #[DataProvider('reservedEmails')]
    public function test_the_anonymization_domain_is_refused_on_the_profile(string $email): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->patch('/profile', ['firstname' => 'A', 'lastname' => 'B', 'email' => $email])
            ->assertSessionHasErrors('email');

        $this->assertNotSame($email, $user->fresh()->email);
    }

    public function test_nobody_can_block_an_anonymization_by_taking_the_old_predictable_address(): void
    {
        $victim = User::factory()->create();
        $this->pendingOrder([[GamesKeys::factory()->reserved()->create(), 5]], $victim);
        User::factory()->create(['email' => "deleted-{$victim->id}@anonymized.invalid"]);

        $this->actingAs($victim)->delete('/profile', ['password' => 'password'])->assertRedirect('/');

        $this->assertGuest();
        $this->assertNotNull(User::query()->findOrFail($victim->id)->anonymized_at);
    }

    public function test_two_anonymized_addresses_are_never_derived_from_the_id_alone(): void
    {
        $user = User::factory()->create();
        $this->pendingOrder([[GamesKeys::factory()->reserved()->create(), 5]], $user);

        $this->actingAs($user)->delete('/profile', ['password' => 'password']);

        $this->assertNotSame("deleted-{$user->id}@anonymized.invalid", User::query()->findOrFail($user->id)->email);
    }

    public function test_the_user_stays_logged_in_when_closing_the_account_fails(): void
    {
        $user = User::factory()->create();
        $this->mock(UserAccountService::class)->shouldReceive('close')->andThrow(new RuntimeException('panne'));

        $this->actingAs($user)->delete('/profile', ['password' => 'password'])->assertServerError();

        $this->assertAuthenticatedAs($user);
    }

    public function test_a_deleted_account_with_a_remember_token_is_not_recreated_by_the_logout(): void
    {
        $user = User::factory()->create(['remember_token' => 'jeton']);

        $this->actingAs($user)->delete('/profile', ['password' => 'password'])->assertRedirect('/');

        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['id' => $user->id]);
    }

    public function test_reset_tokens_are_purged_when_the_account_is_deleted(): void
    {
        $user = User::factory()->create();
        Password::broker()->createToken($user);

        $this->actingAs($user)->delete('/profile', ['password' => 'password']);

        $this->assertDatabaseCount('password_reset_tokens', 0);
    }

    public function test_reset_tokens_are_purged_when_the_account_is_anonymized(): void
    {
        $user = User::factory()->create();
        $this->pendingOrder([[GamesKeys::factory()->reserved()->create(), 5]], $user);
        Password::broker()->createToken($user);

        $this->actingAs($user)->delete('/profile', ['password' => 'password']);

        $this->assertDatabaseCount('password_reset_tokens', 0);
    }

    public function test_reset_tokens_of_the_old_address_are_purged_when_the_email_changes(): void
    {
        $user = User::factory()->create(['email' => 'ancienne@example.test']);
        Password::broker()->createToken($user);

        $this->actingAs($user)->patch('/profile', [
            'firstname' => 'A',
            'lastname' => 'B',
            'email' => 'nouvelle@example.test',
        ]);

        $this->assertDatabaseMissing('password_reset_tokens', ['email' => 'ancienne@example.test']);
    }

    public function test_reset_tokens_stay_when_the_email_does_not_change(): void
    {
        $user = User::factory()->create();
        Password::broker()->createToken($user);

        $this->actingAs($user)->patch('/profile', ['firstname' => 'A', 'lastname' => 'B', 'email' => $user->email]);

        $this->assertDatabaseHas('password_reset_tokens', ['email' => $user->email]);
    }

    public function test_expired_reset_tokens_are_cleared_every_day(): void
    {
        $this->artisan('schedule:list')->expectsOutputToContain('auth:clear-resets');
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

    public function test_a_session_without_any_request_is_closed_when_the_password_changes(): void
    {
        $user = User::factory()->create();

        $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        $this->assertNotNull(session('password_hash_web'));

        $user->forceFill(['password' => Hash::make('change-ailleurs')])->save();
        Auth::forgetGuards();

        $this->get('/profile')
            ->assertRedirect('/login')
            ->assertSessionHas('error', 'Votre session a expiré. Reconnectez-vous.');
    }

    public function test_the_password_hash_is_also_written_at_registration(): void
    {
        $this->post('/register', $this->registration());

        $this->assertNotNull(session('password_hash_web'));
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function writeMethods(): array
    {
        return ['PATCH' => ['patch'], 'PUT' => ['put'], 'DELETE' => ['delete'], 'POST' => ['post']];
    }

    #[DataProvider('writeMethods')]
    public function test_a_write_without_session_gets_a_303_and_a_message(string $method): void
    {
        $url = ['patch' => '/profile', 'put' => '/password', 'delete' => '/profile', 'post' => '/profile/seller-request'][$method];

        $this->{$method}($url)
            ->assertStatus(303)
            ->assertRedirect('/login')
            ->assertSessionHas('error', 'Votre session a expiré. Reconnectez-vous.');
    }

    public function test_a_guest_reading_a_private_page_gets_a_plain_redirection(): void
    {
        $this->get('/profile')
            ->assertStatus(302)
            ->assertRedirect('/login')
            ->assertSessionMissing('error');
    }

    public function test_the_other_session_gets_the_303_too_after_a_password_change(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get('/profile')->assertOk();

        $user->forceFill(['password' => Hash::make('change-ailleurs')])->save();
        Auth::forgetGuards();

        $this->actingAs($user->fresh())
            ->patch('/profile', ['firstname' => 'X', 'lastname' => 'Y', 'email' => $user->email])
            ->assertStatus(303)
            ->assertRedirect('/login')
            ->assertSessionHas('error', 'Votre session a expiré. Reconnectez-vous.');

        $this->assertNotSame('X', $user->fresh()->firstname);
    }

    public function test_firstname_and_lastname_must_fit_in_the_full_name_on_the_profile(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->patch('/profile', ['firstname' => str_repeat('a', 128), 'lastname' => 'B', 'email' => $user->email])
            ->assertSessionHasErrors('firstname');
    }

    public function test_firstname_and_lastname_must_fit_in_the_full_name_at_registration(): void
    {
        $this->post('/register', $this->registration(['lastname' => str_repeat('a', 128)]))
            ->assertSessionHasErrors('lastname');
    }

    public function test_the_longest_accepted_names_fit_in_the_column(): void
    {
        $user = User::factory()->create();
        $longest = str_repeat('a', 127);

        $this->actingAs($user)
            ->patch('/profile', ['firstname' => $longest, 'lastname' => $longest, 'email' => $user->email])
            ->assertSessionHasNoErrors();

        $this->assertSame(255, mb_strlen($user->fresh()->name));
    }

    public function test_a_failed_login_after_anonymization_stays_refused(): void
    {
        $user = User::factory()->create(['email' => 'ada@example.test']);
        $this->pendingOrder([[GamesKeys::factory()->reserved()->create(), 5]], $user);

        $this->actingAs($user)->delete('/profile', ['password' => 'password']);
        Auth::forgetGuards();

        $this->post('/login', [
            'email' => DB::table('users')->where('id', $user->id)->value('email'),
            'password' => 'password',
        ])->assertSessionHasErrors('email');
    }

    public function test_the_login_throttle_key_holds_neither_the_email_nor_the_ip(): void
    {
        $request = LoginRequest::create('/login', 'POST', ['email' => 'Alice@Example.test'], server: ['REMOTE_ADDR' => '203.0.113.9']);
        $key = $request->throttleKey();

        $this->assertStringNotContainsStringIgnoringCase('alice', $key);
        $this->assertStringNotContainsString('203.0.113.9', $key);
        $this->assertSame(
            $key,
            LoginRequest::create('/login', 'POST', ['email' => 'alice@example.test'], server: ['REMOTE_ADDR' => '203.0.113.9'])->throttleKey(),
        );
    }

    public function test_the_login_is_still_throttled_after_five_failures(): void
    {
        $user = User::factory()->create();

        foreach (range(1, 5) as $attempt) {
            $this->post('/login', ['email' => $user->email, 'password' => 'faux'])->assertSessionHasErrors('email');
        }

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertSessionHasErrors('email');

        $this->assertStringStartsWith('Trop de tentatives de connexion.', session('errors')->first('email'));
        $this->assertGuest();
    }

    public function test_a_failed_form_does_not_keep_the_identity_in_the_session(): void
    {
        $this->post('/login', ['email' => 'alice@example.test', 'password' => 'faux'])->assertSessionHasErrors('email');
        $this->assertNull(session('_old_input.email'));

        $this->post('/register', $this->registration(['password_confirmation' => 'different']))
            ->assertSessionHasErrors('password');
        $this->assertNull(session('_old_input.email'));
        $this->assertNull(session('_old_input.firstname'));
        $this->assertNull(session('_old_input.lastname'));
    }
}
