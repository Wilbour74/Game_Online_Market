<?php

namespace Tests\Feature;

use App\Enums\Launcher;
use App\Models\Games;
use App\Models\GamesKeys;
use App\Models\GameType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SurpriseTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  list<float|array{0: float, 1: int}>  $prices  prix bruts, ou [prix, promotion]
     */
    private function game(array $attributes = [], array $prices = [10]): Games
    {
        $game = Games::factory()->create($attributes);

        foreach ($prices as $price) {
            [$amount, $promotion] = is_array($price) ? $price : [$price, null];
            GamesKeys::factory()->create(['game_id' => $game->id, 'price' => $amount, 'promotion' => $promotion]);
        }

        return $game;
    }

    private function genre(string $name): GameType
    {
        return GameType::query()->create(['name' => $name, 'slug' => str($name)->slug()->toString()]);
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    private function draw(array $query = []): array
    {
        return $this->getJson(route('surprise.draw', $query))->assertOk()->json();
    }

    public function test_the_page_lists_genres_budgets_and_the_draw_returns_a_game_on_sale_with_its_best_offer(): void
    {
        $genre = $this->genre('Action');
        $this->genre('Sans jeu');
        $game = $this->game(['initial_price' => 40, 'image' => 'https://img.test/a.jpg'], [20, [30, 50]]);
        $game->types()->attach($genre);
        $cheapest = $game->keys()->where('price', 30)->firstOrFail();

        $this->get(route('surprise.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Surprise/Index')
                ->where('genres', [['slug' => 'action', 'name' => 'Action']])
                ->where('budgets', [10, 20, 30]));

        $response = $this->draw();

        $this->assertSame($game->id, $response['game']['id']);
        $this->assertEquals(15.0, $response['game']['lowest_key_price']);
        $this->assertSame(2, $response['game']['available_keys_count']);
        $this->assertSame($cheapest->id, $response['game']['offer_id']);
        $this->assertFalse($response['reset']);
    }

    public function test_only_games_with_a_key_on_sale_are_drawn(): void
    {
        $onSale = $this->game();
        $this->game([], []);
        $sold = $this->game([], []);
        GamesKeys::factory()->sold()->create(['game_id' => $sold->id, 'price' => 5]);
        $reserved = $this->game([], []);
        GamesKeys::factory()->reserved()->create(['game_id' => $reserved->id, 'price' => 5]);
        $unpriced = $this->game([], []);
        GamesKeys::factory()->create(['game_id' => $unpriced->id, 'price' => null]);
        $suspended = $this->game([], []);
        GamesKeys::factory()->forSeller(User::factory()->create(['suspended_at' => now()]))
            ->create(['game_id' => $suspended->id, 'price' => 5]);

        foreach (range(1, 4) as $ignored) {
            $this->flushSession();
            $this->assertSame($onSale->id, $this->draw()['game']['id']);
        }
    }

    public function test_genre_budget_discount_and_launcher_filters_are_respected(): void
    {
        $action = $this->genre('Action');
        $actionGame = $this->game(['initial_price' => 30], [[30, 40]]);
        $actionGame->types()->attach($action);
        // 10 € pile entrent dans le budget de 10 €, le prix payé compte (30 € à -50 % = 15 €).
        $exactly = $this->game(['initial_price' => null], [10]);
        $this->game(['initial_price' => null], [20.01]);
        $onGog = $this->game(['initial_price' => null], []);
        GamesKeys::factory()->onLauncher(Launcher::GOG)->create(['game_id' => $onGog->id, 'price' => 40]);

        foreach (range(1, 3) as $ignored) {
            $this->flushSession();
            $this->assertSame($actionGame->id, $this->draw(['genre' => 'ACTION'])['game']['id']);
            $this->flushSession();
            $this->assertSame($actionGame->id, $this->draw(['discounted' => 1])['game']['id']);
            $this->flushSession();
            $this->assertSame($exactly->id, $this->draw(['budget' => 10])['game']['id']);
            $this->flushSession();
            $this->assertSame($onGog->id, $this->draw(['launcher' => 'gog'])['game']['id']);
        }

        $this->flushSession();
        $this->assertSame($actionGame->id, $this->draw(['genre' => 'action', 'budget' => 20, 'discounted' => 1])['game']['id']);
    }

    public function test_the_offer_and_prices_follow_the_chosen_launcher(): void
    {
        $game = $this->game([], []);
        GamesKeys::factory()->create(['game_id' => $game->id, 'price' => 8]);
        $gog = GamesKeys::factory()->onLauncher(Launcher::GOG)->create(['game_id' => $game->id, 'price' => 20]);
        GamesKeys::factory()->onLauncher(Launcher::GOG)->create(['game_id' => $game->id, 'price' => 25]);

        $onGog = $this->draw(['launcher' => 'gog'])['game'];
        $this->assertSame($gog->id, $onGog['offer_id']);
        $this->assertEquals(20.0, $onGog['lowest_key_price']);
        $this->assertSame(2, $onGog['available_keys_count']);

        // Le budget compare les prix du launcher choisi.
        $this->assertNull($this->draw(['budget' => 10, 'launcher' => 'gog'])['game']);
    }

    public function test_a_game_is_not_drawn_twice_and_the_list_restarts_when_everything_was_seen(): void
    {
        $games = collect(range(1, 3))->map(fn () => $this->game());

        $drawn = [];
        foreach ($games as $ignored) {
            $response = $this->draw();
            $this->assertFalse($response['reset']);
            $drawn[] = $response['game']['id'];
        }
        $this->assertEqualsCanonicalizing($games->pluck('id')->all(), $drawn);

        $response = $this->draw();

        $this->assertTrue($response['reset']);
        $this->assertSame('Tu as tout vu ! On repart de zéro.', $response['message']);
        $this->assertSame([$response['game']['id']], session('surprise.seen'));
    }

    public function test_without_any_matching_game_a_message_is_returned(): void
    {
        $this->game([], []);
        $this->game([], [50]);

        $response = $this->draw(['budget' => 10]);

        $this->assertNull($response['game']);
        $this->assertSame('Aucun jeu ne correspond, élargis tes filtres.', $response['message']);
    }

    public function test_invalid_filters_are_refused(): void
    {
        $this->genre('Action');
        $this->game();

        foreach ([['budget' => 15], ['genre' => 'inconnu'], ['launcher' => 'origin'], ['discounted' => 0]] as $query) {
            $this->getJson(route('surprise.draw', $query))
                ->assertStatus(422)
                ->assertJsonValidationErrors(array_key_first($query));
        }
    }
}
