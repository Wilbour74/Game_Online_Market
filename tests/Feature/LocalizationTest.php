<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\URL;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class LocalizationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{0: string}>
     */
    public static function languageFiles(): array
    {
        return [
            'auth' => ['auth'],
            'pagination' => ['pagination'],
            'passwords' => ['passwords'],
            'validation' => ['validation'],
        ];
    }

    #[DataProvider('languageFiles')]
    public function test_every_framework_line_is_translated(string $file): void
    {
        $english = require base_path("vendor/laravel/framework/src/Illuminate/Translation/lang/en/{$file}.php");
        $french = require lang_path("fr/{$file}.php");

        $this->assertSame([], array_values(array_diff(
            array_keys(array_filter(Arr::dot($english), 'is_string')),
            array_keys(Arr::dot($french)),
        )));
    }

    public function test_the_application_speaks_french_by_default(): void
    {
        $this->assertSame('fr', app()->getLocale());
        $this->assertStringContainsString("env('APP_LOCALE', 'fr')", file_get_contents(config_path('app.php')));
        $this->assertStringContainsString('APP_LOCALE=fr', file_get_contents(base_path('.env.example')));
        $this->assertStringContainsString('APP_NAME=ggdeals', file_get_contents(base_path('.env.example')));
    }

    public function test_validation_errors_are_in_french(): void
    {
        $this->post('/login', ['email' => '', 'password' => ''])
            ->assertSessionHasErrors(['email' => 'Le champ adresse e-mail est obligatoire.']);
    }

    public function test_the_password_rules_are_in_french(): void
    {
        $this->post('/register', [
            'firstname' => 'Ada',
            'lastname' => 'Test',
            'email' => 'ada@example.test',
            'password' => 'court',
            'password_confirmation' => 'court',
        ])->assertSessionHasErrors(['password' => 'Le champ mot de passe doit contenir au moins 8 caractères.']);
    }

    public function test_the_reset_email_is_in_french(): void
    {
        $mail = (new ResetPassword('jeton'))->toMail(User::factory()->make());

        $this->assertSame('Réinitialisez votre mot de passe', $mail->subject);
        $this->assertSame('Réinitialiser le mot de passe', $mail->actionText);
        $this->assertStringContainsString('expirera dans', implode(' ', $mail->outroLines));
        $this->assertStringContainsString('Bonjour', (string) $mail->render());
        $this->assertStringNotContainsString('Regards', (string) $mail->render());
    }

    public function test_the_verification_email_is_in_french(): void
    {
        URL::forceRootUrl('http://localhost');
        $user = User::factory()->create();

        $mail = (new VerifyEmail)->toMail($user);

        $this->assertSame('Vérifiez votre adresse e-mail', $mail->subject);
        $this->assertSame('Vérifier mon adresse e-mail', $mail->actionText);
    }
}
