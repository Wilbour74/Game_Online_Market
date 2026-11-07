<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HomeRedirectTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_admin_lands_on_the_admin_dashboard_after_login(): void
    {
        $admin = User::factory()->admin()->create();

        $this->post('/login', ['email' => $admin->email, 'password' => 'password'])
            ->assertRedirect(route('admin.dashboard', absolute: false));
    }

    public function test_buyers_and_sellers_land_on_their_profile_after_login(): void
    {
        foreach ([User::factory()->create(), User::factory()->seller()->create()] as $user) {
            $this->post('/login', ['email' => $user->email, 'password' => 'password'])
                ->assertRedirect(route('profile.edit', absolute: false));

            $this->post('/logout');
        }
    }

    public function test_a_new_account_lands_on_its_profile(): void
    {
        $this->post('/register', [
            'firstname' => 'Ada',
            'lastname' => 'Test',
            'email' => 'ada@example.test',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertRedirect(route('profile.edit', absolute: false));
    }

    public function test_the_dashboard_route_redirects_by_role(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->get(route('dashboard'))
            ->assertRedirect(route('admin.dashboard', absolute: false));

        $this->actingAs(User::factory()->create())
            ->get(route('dashboard'))
            ->assertRedirect(route('profile.edit', absolute: false));
    }

    public function test_the_dashboard_route_needs_an_account(): void
    {
        $this->get(route('dashboard'))->assertRedirect('/login');
    }
}
