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

    public function test_it_undercuts_the_cheapest_offer_by_one_cent(): void
    {
        $game = Games::factory()->create(['initial_price' => 59.99]);
        GamesKeys::factory()->create(['game_id' => $game->id, 'price' => 30.00]);
        GamesKeys::factory()->create(['game_id' => $game->id, 'price' => 24.99]);

        $this->assertEquals(
            ['price' => 24.98, 'source' => 'offer', 'reference' => 24.99, 'floored' => false],
            $this->suggestion(User::factory()->seller()->create(), $game),
        );
    }

    public function test_the_paid_price_after_promotion_is_the_reference(): void
    {
        $game = Games::factory()->create();
        GamesKeys::factory()->create(['game_id' => $game->id, 'price' => 20.00, 'promotion' => 50]);
        GamesKeys::factory()->create(['game_id' => $game->id, 'price' => 15.00]);

        $this->assertSame(9.99, $this->suggestion(User::factory()->seller()->create(), $game)['price']);
    }

    public function test_only_offers_on_the_same_launcher_count(): void
    {
        $game = Games::factory()->create(['initial_price' => 40.00]);
        GamesKeys::factory()->onLauncher(Launcher::GOG)->create(['game_id' => $game->id, 'price' => 5.00]);

        $this->assertEquals(
            ['price' => 36.0, 'source' => 'initial_price', 'reference' => 40.0, 'floored' => false],
            $this->suggestion(User::factory()->seller()->create(), $game, 'steam'),
        );
        $this->assertEquals(4.99, $this->suggestion(User::factory()->seller()->create(), $game, 'gog')['price']);
    }

    public function test_without_offer_it_proposes_ninety_percent_of_the_initial_price(): void
    {
        $game = Games::factory()->create(['initial_price' => 29.99]);

        $this->assertEquals(
            ['price' => 26.99, 'source' => 'initial_price', 'reference' => 29.99, 'floored' => false],
            $this->suggestion(User::factory()->seller()->create(), $game),
        );
    }

    public function test_without_offer_nor_initial_price_there_is_no_suggestion(): void
    {
        $game = Games::factory()->create(['initial_price' => null]);

        $this->assertNull($this->suggestion(User::factory()->seller()->create(), $game));
    }

    public function test_the_suggestion_never_goes_below_fifty_cents(): void
    {
        $seller = User::factory()->seller()->create();

        $cheap = Games::factory()->create();
        GamesKeys::factory()->create(['game_id' => $cheap->id, 'price' => 0.50]);
        $this->assertEquals(
            ['price' => 0.5, 'source' => 'offer', 'reference' => 0.5, 'floored' => true],
            $this->suggestion($seller, $cheap),
        );

        $almost = Games::factory()->create();
        GamesKeys::factory()->create(['game_id' => $almost->id, 'price' => 0.51]);
        $this->assertEquals(0.5, $this->suggestion($seller, $almost)['price']);
        $this->assertFalse($this->suggestion($seller, $almost)['floored']);

        $free = Games::factory()->create(['initial_price' => 0.40]);
        $this->assertEquals(
            ['price' => 0.5, 'source' => 'initial_price', 'reference' => 0.4, 'floored' => true],
            $this->suggestion($seller, $free),
        );
    }

    public function test_reserved_sold_unpriced_and_suspended_offers_are_ignored(): void
    {
        $game = Games::factory()->create(['initial_price' => 50.00]);
        GamesKeys::factory()->reserved()->create(['game_id' => $game->id, 'price' => 1.00]);
        GamesKeys::factory()->sold()->create(['game_id' => $game->id, 'price' => 2.00]);
        GamesKeys::factory()->create(['game_id' => $game->id, 'price' => null]);
        GamesKeys::factory()->forSeller(User::factory()->seller()->suspended()->create())
            ->create(['game_id' => $game->id, 'price' => 3.00]);
        GamesKeys::factory()->create(['game_id' => $game->id, 'price' => 20.00]);

        $this->assertSame(19.99, $this->suggestion(User::factory()->seller()->create(), $game)['price']);
    }

    public function test_the_sellers_own_offers_do_not_count(): void
    {
        $seller = User::factory()->seller()->create();
        $game = Games::factory()->create(['initial_price' => 50.00]);
        GamesKeys::factory()->forSeller($seller)->create(['game_id' => $game->id, 'price' => 10.00]);

        // Seule offre : la sienne. On retombe sur le prix initial.
        $this->assertSame('initial_price', $this->suggestion($seller, $game)['source']);

        GamesKeys::factory()->forSeller(User::factory()->seller()->create())->create(['game_id' => $game->id, 'price' => 12.00]);

        $this->assertSame(11.99, $this->suggestion($seller, $game)['price']);
    }

    public function test_the_sellers_own_cheaper_offer_never_lowers_the_suggestion(): void
    {
        $seller = User::factory()->seller()->create();
        $game = Games::factory()->create(['initial_price' => 50.00]);
        GamesKeys::factory()->forSeller($seller)->create(['game_id' => $game->id, 'price' => 5.00]);
        GamesKeys::factory()->forSeller(User::factory()->seller()->create())->create(['game_id' => $game->id, 'price' => 20.00]);

        $this->assertEquals(
            ['price' => 19.99, 'source' => 'offer', 'reference' => 20.0, 'floored' => false],
            $this->suggestion($seller, $game),
        );
    }

    public function test_a_seller_alone_on_the_game_gets_ninety_percent_of_the_initial_price(): void
    {
        $seller = User::factory()->seller()->create();
        $game = Games::factory()->create(['initial_price' => 40.00]);
        GamesKeys::factory()->forSeller($seller)->count(2)->create(['game_id' => $game->id, 'price' => 7.00]);

        $this->assertEquals(
            ['price' => 36.0, 'source' => 'initial_price', 'reference' => 40.0, 'floored' => false],
            $this->suggestion($seller, $game),
        );
    }

    public function test_the_route_checks_its_inputs(): void
    {
        $seller = User::factory()->seller()->create();
        $game = Games::factory()->create();

        $this->actingAs($seller)->getJson('/seller/games/price-suggestion')
            ->assertUnprocessable()->assertJsonValidationErrors(['game_id', 'launcher']);
        $this->actingAs($seller)->getJson('/seller/games/price-suggestion?game_id=999999&launcher=steam')
            ->assertJsonValidationErrors('game_id');
        $this->actingAs($seller)->getJson('/seller/games/price-suggestion?game_id='.$game->id.'&launcher=nope')
            ->assertJsonValidationErrors('launcher');
        $this->actingAs($seller)->getJson('/seller/games/price-suggestion?game_id[]=1&launcher=steam')
            ->assertJsonValidationErrors('game_id');
    }

    public function test_buyers_and_guests_cannot_use_the_route(): void
    {
        $game = Games::factory()->create();
        $url = '/seller/games/price-suggestion?game_id='.$game->id.'&launcher=steam';

        $this->actingAs(User::factory()->create())->getJson($url)->assertForbidden();
        $this->getJson($url)->assertForbidden();
    }
}
