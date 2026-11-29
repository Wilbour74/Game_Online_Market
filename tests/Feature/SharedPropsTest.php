<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsSales;
use Tests\TestCase;

class SharedPropsTest extends TestCase
{
    use BuildsSales, RefreshDatabase;

    public function test_auth_user_is_a_white_list(): void
    {
        $user = User::factory()->seller()->create();

        $auth = $this->props($this->actingAs($user)->get('/profile'))['auth']['user'];

        $this->assertSame(
            ['id', 'name', 'firstname', 'lastname', 'email', 'email_verified_at', 'role', 'seller_status', 'needs_seller_profile'],
            array_keys($auth),
        );
        $this->assertSame('seller', $auth['role']);
        $this->assertSame('approved', $auth['seller_status']);
    }

    public function test_auth_user_is_null_for_guests_and_flash_is_always_present(): void
    {
        $props = $this->props($this->get('/login'));

        $this->assertNull($props['auth']['user']);
        $this->assertSame(['success' => null, 'error' => null], $props['flash']);
    }

    public function test_the_reservation_duration_is_shared(): void
    {
        config(['services.stripe.reservation_minutes' => 32]);

        $this->assertSame(32, $this->props($this->get('/login'))['reservation_minutes']);
    }

    public function test_flash_messages_are_shared(): void
    {
        $user = User::factory()->create();

        $props = $this->props($this->actingAs($user)->withSession(['success' => 'Fait.'])->get('/profile'));

        $this->assertSame('Fait.', $props['flash']['success']);
    }
}
