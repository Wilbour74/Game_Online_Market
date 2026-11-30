<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HomeRedirectTest extends TestCase
{
    use RefreshDatabase;

    public function test_each_role_lands_on_its_own_page_after_login_and_on_the_dashboard_route(): void
    {
        $admin = User::factory()->admin()->create();
        $buyer = User::factory()->create();
        $seller = User::factory()->seller()->create();

        foreach ([[$admin, 'admin.dashboard'], [$buyer, 'profile.edit'], [$seller, 'profile.edit']] as [$user, $route]) {
            $this->post('/login', ['email' => $user->email, 'password' => 'password'])
                ->assertRedirect(route($route, absolute: false));

            $this->get(route('dashboard'))->assertRedirect(route($route, absolute: false));

            $this->post('/logout');
        }
    }
}
