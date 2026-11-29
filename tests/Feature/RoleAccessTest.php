<?php

namespace Tests\Feature;

use App\Models\GamesKeys;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RoleAccessTest extends TestCase
{
    use RefreshDatabase;

    private const SELLER_ROUTES = [
        ['get', '/seller/keys'],
        ['get', '/seller/games/search?q=a'],
        ['post', '/seller/keys'],
        ['patch', '/seller/keys/{key}'],
        ['delete', '/seller/keys/{key}'],
        ['get', '/seller/stats'],
    ];

    private const ADMIN_ROUTES = [
        ['get', '/admin'],
        ['get', '/admin/users'],
        ['patch', '/admin/users/{user}/role'],
        ['patch', '/admin/users/{user}/suspension'],
        ['patch', '/admin/users/{user}/seller-request'],
        ['get', '/admin/orders'],
        ['get', '/admin/keys'],
        ['delete', '/admin/keys/{key}'],
    ];

    private function url(string $path): string
    {
        $key = GamesKeys::factory()->create();

        return strtr($path, ['{key}' => (string) $key->id, '{user}' => (string) User::factory()->create()->id]);
    }

    public function test_guests_are_redirected_to_login(): void
    {
        foreach ([...self::SELLER_ROUTES, ...self::ADMIN_ROUTES, ['get', '/profile'], ['post', '/profile/seller-request']] as [$method, $path]) {
            $this->{$method}($this->url($path))->assertRedirect('/login');
        }
    }

    public function test_buyers_cannot_reach_seller_or_admin_routes(): void
    {
        $buyer = User::factory()->create();

        foreach ([...self::SELLER_ROUTES, ...self::ADMIN_ROUTES] as [$method, $path]) {
            $this->actingAs($buyer)->{$method}($this->url($path))->assertForbidden();
        }
    }

    public function test_sellers_cannot_reach_admin_routes_nor_ask_to_become_seller(): void
    {
        $seller = User::factory()->seller()->create();

        foreach (self::ADMIN_ROUTES as [$method, $path]) {
            $this->actingAs($seller)->{$method}($this->url($path))->assertForbidden();
        }
        $this->actingAs($seller)->post('/profile/seller-request')->assertForbidden();
        $this->actingAs(User::factory()->admin()->create())->post('/profile/seller-request')->assertForbidden();
    }

    public function test_sellers_and_admins_reach_their_pages(): void
    {
        $seller = User::factory()->seller()->create();
        $admin = User::factory()->admin()->create();

        $this->actingAs($seller)->get('/seller/keys')->assertOk();
        $this->actingAs($seller)->get('/seller/stats')->assertOk();
        foreach (['/seller/keys', '/seller/stats', '/admin', '/admin/users', '/admin/orders', '/admin/keys'] as $url) {
            $this->actingAs($admin)->get($url)->assertOk();
        }
    }
}
