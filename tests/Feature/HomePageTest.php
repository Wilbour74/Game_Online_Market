<?php

namespace Tests\Feature;

use App\Models\Games;
use App\Models\GamesKeys;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class HomePageTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_home_page_features_the_biggest_discount_and_lists_only_games_on_sale_by_discount(): void
    {
        $small = Games::factory()->create(['name' => 'Small deal', 'initial_price' => 50]);
        $big = Games::factory()->create(['name' => 'Big deal', 'initial_price' => 50]);
        $medium = Games::factory()->create(['name' => 'Medium deal', 'initial_price' => 50]);
        $unsold = Games::factory()->create(['name' => 'Sold out', 'initial_price' => 50]);
        $dearer = Games::factory()->create(['name' => 'Dearer than the shops', 'initial_price' => 10]);

        GamesKeys::factory()->create(['game_id' => $small->id, 'price' => 45]);
        GamesKeys::factory()->create(['game_id' => $big->id, 'price' => 20]);
        // Le prix payé compte : 40 € moins 25 % de promotion font 30 €.
        GamesKeys::factory()->create(['game_id' => $medium->id, 'price' => 40, 'promotion' => 25]);
        GamesKeys::factory()->sold()->create(['game_id' => $unsold->id, 'price' => 1]);
        GamesKeys::factory()->create(['game_id' => $dearer->id, 'price' => 30]);

        $this->get('/')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Welcome')
                ->where('featured.name', 'Big deal')
                ->where('featured.lowest_key_price', 20)
                ->where('deals.0.name', 'Medium deal')
                ->where('deals.1.name', 'Small deal')
                ->has('deals', 2)
                ->where('ai_search_enabled', false));
    }
}
