<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Le bouton Précédent ne doit rien réafficher d'un compte dont la session est
 * fermée : l'historique est chiffré et vidé à chaque fin de session.
 */
class HistoryPrivacyTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, mixed>
     */
    private function page(TestResponse $response): array
    {
        return $response->assertOk()->viewData('page');
    }

    public function test_every_page_encrypts_the_browser_history(): void
    {
        $this->assertTrue($this->page($this->get('/login'))['encryptHistory']);
        $this->assertTrue($this->page($this->actingAs(User::factory()->create())->get('/profile'))['encryptHistory']);
    }

    public function test_the_history_is_kept_while_the_session_lives(): void
    {
        $this->actingAs(User::factory()->create());

        $this->assertFalse($this->page($this->get('/profile'))['clearHistory']);
    }

    public function test_logging_out_clears_the_history(): void
    {
        $this->actingAs(User::factory()->create());

        $this->post('/logout')->assertRedirect('/');

        $this->assertTrue($this->page($this->get('/'))['clearHistory']);
        $this->assertFalse($this->page($this->get('/'))['clearHistory']);
    }

    public function test_closing_the_account_clears_the_history(): void
    {
        $this->actingAs(User::factory()->create());

        $this->delete('/profile', ['password' => 'password'])->assertRedirect('/');

        $this->assertTrue($this->page($this->get('/'))['clearHistory']);
    }

    public function test_a_suspended_account_loses_its_history(): void
    {
        $this->actingAs(User::factory()->suspended()->create());

        $this->get('/profile')->assertRedirect('/login');

        $this->assertTrue($this->page($this->get('/login'))['clearHistory']);
    }

    public function test_a_session_closed_by_a_password_change_loses_its_history(): void
    {
        $user = User::factory()->create();
        $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        $this->get('/profile')->assertOk();

        // Mot de passe changé depuis un autre appareil.
        $user->forceFill(['password' => 'un-autre-mot-de-passe'])->save();
        Auth::forgetGuards();

        $this->get('/profile')->assertRedirect('/login');

        $this->assertTrue($this->page($this->get('/login'))['clearHistory']);
    }
}
