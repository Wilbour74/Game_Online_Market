<?php

namespace Tests\Feature;

use App\Models\GamesKeys;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PaginationTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_page_past_the_end_redirects_to_the_last_one_on_every_list(): void
    {
        $admin = User::factory()->admin()->create();
        User::factory()->count(16)->create();
        Order::factory()->count(16)->create(['user_id' => $admin->id]);
        GamesKeys::factory()->count(16)->forSeller($admin)->create();

        $this->actingAs($admin);

        foreach (['/profile/orders', '/seller/keys', '/admin/users', '/admin/orders', '/admin/keys'] as $url) {
            $response = $this->get("{$url}?page=99");

            $response->assertRedirect();
            $this->assertStringEndsWith("{$url}?page=2", $response->headers->get('Location'));
        }
    }

    public function test_the_redirection_keeps_the_filters(): void
    {
        $admin = User::factory()->admin()->create();
        Order::factory()->count(16)->create();

        $response = $this->actingAs($admin)->get('/admin/orders?status=awaiting%20payment&page=99');

        $location = urldecode($response->headers->get('Location'));
        $this->assertStringContainsString('status=awaiting payment', $location);
        $this->assertStringContainsString('page=2', $location);
    }

    public function test_an_empty_list_redirects_to_its_first_page(): void
    {
        $response = $this->actingAs(User::factory()->create())->get('/profile/orders?page=5');

        $this->assertStringEndsWith('/profile/orders?page=1', $response->headers->get('Location'));
    }

    public function test_the_last_existing_page_is_served(): void
    {
        $admin = User::factory()->admin()->create();
        Order::factory()->count(16)->create();

        $this->actingAs($admin)->get('/admin/orders?page=2')->assertOk();
    }
}
