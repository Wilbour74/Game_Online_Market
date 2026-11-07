<?php

namespace Tests\Feature;

use App\Models\GamesKeys;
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

    public function test_a_forbidden_page_is_rendered_with_the_error_component(): void
    {
        $response = $this->actingAs(User::factory()->create())->get('/admin')->assertForbidden();

        $this->assertSame('Error', $this->pageName($response));
        $this->assertSame(403, $this->props($response)['status']);
    }

    public function test_an_unknown_url_is_rendered_with_the_shared_props(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/nulle-part')->assertNotFound();

        $this->assertSame('Error', $this->pageName($response));
        $this->assertSame(404, $this->props($response)['status']);
        $this->assertSame($user->id, $this->props($response)['auth']['user']['id']);
    }

    public function test_an_unknown_model_is_a_404_page_with_the_shared_props(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/profile/orders/999999')->assertNotFound();

        $this->assertSame('Error', $this->pageName($response));
        $this->assertSame($user->id, $this->props($response)['auth']['user']['id']);
        $this->assertSame(['success' => null, 'error' => null], $this->props($response)['flash']);
    }

    public function test_a_suspended_account_is_logged_out_even_on_an_unknown_model(): void
    {
        $this->actingAs(User::factory()->suspended()->create())
            ->get('/profile/orders/999999')
            ->assertRedirect('/login');
    }

    public function test_a_wrong_method_is_rendered(): void
    {
        $response = $this->patch('/login')->assertStatus(405);

        $this->assertSame('Error', $this->pageName($response));
        $this->assertSame(405, $this->props($response)['status']);
    }

    public function test_too_many_requests_are_rendered(): void
    {
        $user = User::factory()->unverified()->create();

        foreach (range(1, 6) as $attempt) {
            $this->actingAs($user)->post('/email/verification-notification');
        }

        $response = $this->actingAs($user)->post('/email/verification-notification')->assertStatus(429);

        $this->assertSame('Error', $this->pageName($response));
        $this->assertSame(429, $this->props($response)['status']);
    }

    public function test_the_home_page_no_longer_exposes_the_stack_versions(): void
    {
        $props = $this->props($this->get('/')->assertOk());

        $this->assertArrayNotHasKey('laravelVersion', $props);
        $this->assertArrayNotHasKey('phpVersion', $props);
    }

    public function test_a_503_is_rendered(): void
    {
        $response = $this->get($this->route(fn () => abort(503)))->assertStatus(503);

        $this->assertSame('Error', $this->pageName($response));
        $this->assertSame(503, $this->props($response)['status']);
    }

    public function test_a_500_is_rendered_outside_local(): void
    {
        $response = $this->get($this->route(fn () => throw new RuntimeException('panne')))->assertStatus(500);

        $this->assertSame('Error', $this->pageName($response));
        $this->assertSame(500, $this->props($response)['status']);
    }

    public function test_a_500_keeps_the_debug_screen_in_local(): void
    {
        $this->app['env'] = 'local';

        $response = $this->get($this->route(fn () => throw new RuntimeException('panne')))->assertStatus(500);

        $this->assertNull($response->original['page'] ?? null);
    }

    public function test_an_expired_page_goes_back_with_a_flash(): void
    {
        $this->from('/login')
            ->get($this->route(fn () => abort(419)))
            ->assertStatus(303)
            ->assertRedirect('/login')
            ->assertSessionHas('error', 'La page a expiré. Réessayez.');
    }

    public function test_json_clients_keep_json_errors(): void
    {
        $this->actingAs(User::factory()->create())
            ->getJson('/seller/games/search')
            ->assertForbidden()
            ->assertJsonStructure(['message']);
    }

    public function test_a_validation_failure_is_not_turned_into_an_error_page(): void
    {
        $seller = User::factory()->seller()->create();
        $key = GamesKeys::factory()->forSeller($seller)->create();

        $this->actingAs($seller)
            ->from('/seller/keys')
            ->patch("/seller/keys/{$key->id}", ['price' => 0])
            ->assertRedirect('/seller/keys')
            ->assertSessionHasErrors('price');
    }
}
