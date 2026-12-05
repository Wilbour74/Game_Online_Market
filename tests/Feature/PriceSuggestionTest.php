<?php

namespace Tests\Feature;

use App\Enums\Launcher;
use App\Models\Games;
use App\Models\GamesKeys;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PriceSuggestionTest extends TestCase
{
    use RefreshDatabase;

    private function suggestion(User $seller, Games $game, string $launcher = 'steam'): ?array
    {
        return $this->actingAs($seller)
            ->getJson('/seller/games/price-suggestion?'.http_build_query(['game_id' => $game->id, 'launcher' => $launcher]))
            ->assertOk()
            ->json('suggestion');
    }

    public function test_it_undercuts_the_cheapest_offer_falls_back_on_the_initial_price_and_never_goes_below_fifty_cents(): void
    {
        $seller = User::factory()->seller()->create();

        $game = Games::factory()->create(['initial_price' => 59.99]);
        GamesKeys::factory()->create(['game_id' => $game->id, 'price' => 30.00]);
        GamesKeys::factory()->create(['game_id' => $game->id, 'price' => 24.99]);
        $this->assertEquals(
            ['price' => 24.98, 'source' => 'offer', 'reference' => 24.99, 'floored' => false],
            $this->suggestion($seller, $game),
        );

        $noOffer = Games::factory()->create(['initial_price' => 29.99]);
        $this->assertEquals(
            ['price' => 26.99, 'source' => 'initial_price', 'reference' => 29.99, 'floored' => false],
            $this->suggestion($seller, $noOffer),
        );

        $cheap = Games::factory()->create();
        GamesKeys::factory()->create(['game_id' => $cheap->id, 'price' => 0.50]);
        $this->assertEquals(
            ['price' => 0.5, 'source' => 'offer', 'reference' => 0.5, 'floored' => true],
            $this->suggestion($seller, $cheap),
        );
    }

    public function test_reserved_sold_unpriced_suspended_other_launcher_and_own_offers_are_ignored(): void
    {
        $seller = User::factory()->seller()->create();
        $game = Games::factory()->create(['initial_price' => 50.00]);
        GamesKeys::factory()->reserved()->create(['game_id' => $game->id, 'price' => 1.00]);
        GamesKeys::factory()->sold()->create(['game_id' => $game->id, 'price' => 2.00]);
        GamesKeys::factory()->create(['game_id' => $game->id, 'price' => null]);
        GamesKeys::factory()->forSeller(User::factory()->seller()->suspended()->create())
            ->create(['game_id' => $game->id, 'price' => 3.00]);
        GamesKeys::factory()->onLauncher(Launcher::GOG)->create(['game_id' => $game->id, 'price' => 5.00]);
        GamesKeys::factory()->forSeller($seller)->create(['game_id' => $game->id, 'price' => 10.00]);

        // Rien d'exploitable : on retombe sur le prix initial.
        $this->assertSame('initial_price', $this->suggestion($seller, $game)['source']);

        GamesKeys::factory()->create(['game_id' => $game->id, 'price' => 20.00]);

        $this->assertSame(19.99, $this->suggestion($seller, $game)['price']);
    }

    public function test_the_route_checks_its_inputs_and_is_closed_to_buyers_and_guests(): void
    {
        $seller = User::factory()->seller()->create();
        $game = Games::factory()->create();

        $this->actingAs($seller)->getJson('/seller/games/price-suggestion')
            ->assertUnprocessable()->assertJsonValidationErrors(['game_id', 'launcher']);
        $this->actingAs($seller)->getJson('/seller/games/price-suggestion?game_id='.$game->id.'&launcher=nope')
            ->assertJsonValidationErrors('launcher');

        $url = '/seller/games/price-suggestion?game_id='.$game->id.'&launcher=steam';
        $this->actingAs(User::factory()->create())->getJson($url)->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->getJson($url)->assertUnauthorized();
    }
}
