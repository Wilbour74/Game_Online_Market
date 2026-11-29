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

    public function test_the_history_is_encrypted_then_cleared_whenever_the_session_ends(): void
    {
        $this->assertTrue($this->page($this->get('/login'))['encryptHistory']);

        $this->actingAs(User::factory()->create());
        $page = $this->page($this->get('/profile'));
        $this->assertTrue($page['encryptHistory']);
        $this->assertFalse($page['clearHistory']);

        $this->post('/logout')->assertRedirect('/');
        $this->assertTrue($this->page($this->get('/'))['clearHistory']);
        $this->assertFalse($this->page($this->get('/'))['clearHistory']);

        $this->actingAs(User::factory()->create());
        $this->delete('/profile', ['password' => 'password'])->assertRedirect('/');
        $this->assertTrue($this->page($this->get('/'))['clearHistory']);

        $this->actingAs(User::factory()->suspended()->create());
        $this->get('/profile')->assertRedirect('/login');
        $this->assertTrue($this->page($this->get('/login'))['clearHistory']);

        // Mot de passe changé depuis un autre appareil.
        $user = User::factory()->create();
        $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        $this->get('/profile')->assertOk();
        $user->forceFill(['password' => 'un-autre-mot-de-passe'])->save();
        Auth::forgetGuards();
        $this->get('/profile')->assertRedirect('/login');
        $this->assertTrue($this->page($this->get('/login'))['clearHistory']);
    }
}
