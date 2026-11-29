<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Tests\TestCase;

class LocalizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_framework_line_is_translated(): void
    {
        foreach (['auth', 'pagination', 'passwords', 'validation'] as $file) {
            $english = require base_path("vendor/laravel/framework/src/Illuminate/Translation/lang/en/{$file}.php");
            $french = require lang_path("fr/{$file}.php");

            $this->assertSame([], array_values(array_diff(
                array_keys(array_filter(Arr::dot($english), 'is_string')),
                array_keys(Arr::dot($french)),
            )), $file);
        }
    }

    public function test_the_application_speaks_french_by_default(): void
    {
        $this->assertSame('fr', app()->getLocale());
        $this->assertStringContainsString("env('APP_LOCALE', 'fr')", file_get_contents(config_path('app.php')));
        $this->assertStringContainsString('APP_LOCALE=fr', file_get_contents(base_path('.env.example')));
        $this->assertStringContainsString('APP_NAME=ggdeals', file_get_contents(base_path('.env.example')));

        $this->post('/login', ['email' => '', 'password' => ''])
            ->assertSessionHasErrors(['email' => 'Le champ adresse e-mail est obligatoire.']);
    }

    public function test_the_reset_email_is_in_french(): void
    {
        $mail = (new ResetPassword('jeton'))->toMail(User::factory()->make());

        $this->assertSame('Réinitialise ton mot de passe', $mail->subject);
        $this->assertSame('Réinitialiser le mot de passe', $mail->actionText);
        $this->assertStringContainsString('expirera dans', implode(' ', $mail->outroLines));
        $this->assertStringContainsString('Bonjour', (string) $mail->render());
        $this->assertStringNotContainsString('Regards', (string) $mail->render());
    }
}
