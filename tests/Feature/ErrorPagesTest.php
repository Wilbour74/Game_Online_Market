<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\Support\BuildsSales;
use Tests\TestCase;

class ErrorPagesTest extends TestCase
{
    use BuildsSales, RefreshDatabase;

    private function route(callable $action): string
    {
        Route::middleware('web')->get('/_test/erreur', $action);

        return '/_test/erreur';
    }

    public function test_forbidden_and_unknown_pages_are_rendered_with_the_error_component(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/admin')->assertForbidden();
        $this->assertSame('Error', $this->pageName($response));
        $this->assertSame(403, $this->props($response)['status']);

        $response = $this->actingAs($user)->get('/profile/orders/999999')->assertNotFound();
        $this->assertSame('Error', $this->pageName($response));
        $this->assertSame($user->id, $this->props($response)['auth']['user']['id']);

        $this->actingAs(User::factory()->suspended()->create())
            ->get('/profile/orders/999999')
            ->assertRedirect('/login');
    }

    public function test_a_get_on_a_post_only_route_is_a_405_and_an_unknown_url_stays_a_404(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/cart/items')->assertStatus(405);
        $this->assertSame('Error', $this->pageName($response));
        $this->assertSame(405, $this->props($response)['status']);
        $this->assertStringContainsString('POST', $response->headers->get('Allow'));

        $this->actingAs($user)->get('/cette-page-nexiste-pas')->assertNotFound();
    }

    public function test_a_500_is_rendered_outside_local(): void
    {
        $response = $this->get($this->route(fn () => throw new RuntimeException('panne')))->assertStatus(500);

        $this->assertSame('Error', $this->pageName($response));
        $this->assertSame(500, $this->props($response)['status']);
    }

    public function test_an_expired_page_goes_back_with_a_flash(): void
    {
        $this->from('/login')
            ->get($this->route(fn () => abort(419)))
            ->assertStatus(303)
            ->assertRedirect('/login')
            ->assertSessionHas('error', 'La page a expiré. Réessaie.');
    }

    public function test_json_clients_keep_json_errors(): void
    {
        $this->actingAs(User::factory()->create())
            ->getJson('/seller/games/search')
            ->assertForbidden()
            ->assertJsonStructure(['message']);
    }
}
