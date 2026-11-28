<?php

namespace Tests\Feature;

use App\Models\GamesKeys;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RoleAccessTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function sellerRoutes(): array
    {
        return [
            'liste des clés' => ['get', '/seller/keys'],
            'recherche de jeux' => ['get', '/seller/games/search?q=a'],
            'prix suggéré' => ['get', '/seller/games/price-suggestion'],
            'ajout de clé' => ['post', '/seller/keys'],
            'modification de clé' => ['patch', '/seller/keys/{key}'],
            'retrait de clé' => ['delete', '/seller/keys/{key}'],
            'statistiques' => ['get', '/seller/stats'],
        ];
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function adminRoutes(): array
    {
        return [
            'tableau de bord' => ['get', '/admin'],
            'utilisateurs' => ['get', '/admin/users'],
            'rôle' => ['patch', '/admin/users/{user}/role'],
            'suspension' => ['patch', '/admin/users/{user}/suspension'],
            'demande vendeur' => ['patch', '/admin/users/{user}/seller-request'],
            'commandes' => ['get', '/admin/orders'],
            'offres' => ['get', '/admin/keys'],
            'retrait d\'offre' => ['delete', '/admin/keys/{key}'],
        ];
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function authenticatedRoutes(): array
    {
        return [
            ...self::sellerRoutes(),
            ...self::adminRoutes(),
            'profil' => ['get', '/profile'],
            'mes commandes' => ['get', '/profile/orders'],
            'demande vendeur du profil' => ['post', '/profile/seller-request'],
        ];
    }

    private function url(string $path): string
    {
        $key = GamesKeys::factory()->create();

        return strtr($path, ['{key}' => (string) $key->id, '{user}' => (string) User::factory()->create()->id]);
    }

    #[DataProvider('authenticatedRoutes')]
    public function test_guests_are_redirected_to_login(string $method, string $path): void
    {
        $this->{$method}($this->url($path))->assertRedirect('/login');
    }

    #[DataProvider('sellerRoutes')]
    public function test_seller_routes_are_forbidden_to_buyers(string $method, string $path): void
    {
        $this->actingAs(User::factory()->create())
            ->{$method}($this->url($path))
            ->assertForbidden();
    }

    #[DataProvider('adminRoutes')]
    public function test_admin_routes_are_forbidden_to_buyers(string $method, string $path): void
    {
        $this->actingAs(User::factory()->create())
            ->{$method}($this->url($path))
            ->assertForbidden();
    }

    #[DataProvider('adminRoutes')]
    public function test_admin_routes_are_forbidden_to_sellers(string $method, string $path): void
    {
        $this->actingAs(User::factory()->seller()->create())
            ->{$method}($this->url($path))
            ->assertForbidden();
    }

    public function test_sellers_reach_seller_pages(): void
    {
        $seller = User::factory()->seller()->create();

        $this->actingAs($seller)->get('/seller/keys')->assertOk();
        $this->actingAs($seller)->get('/seller/stats')->assertOk();
    }

    public function test_admins_reach_seller_and_admin_pages(): void
    {
        $admin = User::factory()->admin()->create();

        foreach (['/seller/keys', '/seller/stats', '/admin', '/admin/users', '/admin/orders', '/admin/keys'] as $url) {
            $this->actingAs($admin)->get($url)->assertOk();
        }
    }

    public function test_only_plain_buyers_can_ask_to_become_seller(): void
    {
        $this->actingAs(User::factory()->seller()->create())->post('/profile/seller-request')->assertForbidden();
        $this->actingAs(User::factory()->admin()->create())->post('/profile/seller-request')->assertForbidden();
    }
}
