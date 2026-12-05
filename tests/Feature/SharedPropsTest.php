<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsSales;
use Tests\TestCase;

class SharedPropsTest extends TestCase
{
    use BuildsSales, RefreshDatabase;

    public function test_shared_props_expose_a_white_listed_user_and_always_a_flash(): void
    {
        $user = User::factory()->seller()->create();

        $auth = $this->props($this->actingAs($user)->get('/profile'))['auth']['user'];

        $this->assertSame(
            ['id', 'name', 'firstname', 'lastname', 'email', 'email_verified_at', 'role', 'seller_status', 'needs_seller_profile'],
            array_keys($auth),
        );
        $this->assertSame('seller', $auth['role']);
        $this->assertSame('approved', $auth['seller_status']);

        $this->app['auth']->forgetGuards();
        $props = $this->props($this->get('/login'));

        $this->assertNull($props['auth']['user']);
        $this->assertSame(['success' => null, 'error' => null], $props['flash']);
    }
}
