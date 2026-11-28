<?php

namespace Tests\Feature;

use App\Enums\Launcher;
use App\Models\Games;
use App\Models\GamesKeys;
use App\Models\GameType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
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

    public function test_the_page_lists_genres_budgets_and_a_reel_of_covers(): void
    {
        $action = $this->genre('Action');
        $this->genre('Sans jeu');
        $game = $this->game(['image' => 'https://img.test/a.jpg']);
        $game->types()->attach($action);
        $this->game(['image' => 'https://img.test/b.jpg'], []);

        $this->get(route('surprise.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Surprise/Index')
                ->where('genres', [['slug' => 'action', 'name' => 'Action']])
                ->where('budgets', [10, 20, 30])
                ->has('reel', 1)
                ->where('reel.0.id', $game->id));
    }

    public function test_the_draw_returns_a_game_on_sale_with_its_best_offer(): void
    {
        $genre = $this->genre('Action');
        $game = $this->game(['initial_price' => 40, 'image' => 'https://img.test/a.jpg'], [20, [30, 50]]);
        $game->types()->attach($genre);
        $cheapest = $game->keys()->where('price', 30)->firstOrFail();

        $response = $this->draw();

        $this->assertSame($game->id, $response['game']['id']);
        $this->assertSame([['name' => 'Action']], $response['game']['types']);
        $this->assertEquals(15.0, $response['game']['lowest_key_price']);
        $this->assertEquals(40.0, $response['game']['initial_price']);
        $this->assertSame(2, $response['game']['available_keys_count']);
        $this->assertSame($cheapest->id, $response['game']['offer_id']);
        $this->assertSame(route('games.show', $game, false), $response['game']['url']);
        $this->assertFalse($response['reset']);
        $this->assertNull($response['message']);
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

        foreach (range(1, 5) as $ignored) {
            $this->flushSession();
            $this->assertSame($onSale->id, $this->draw()['game']['id']);
        }
    }

    public function test_the_genre_filter_is_respected(): void
    {
        $action = $this->genre('Action');
        $rpg = $this->genre('RPG');
        $actionGame = $this->game();
        $actionGame->types()->attach($action);
        $this->game()->types()->attach($rpg);
        $this->game();

        foreach (range(1, 4) as $ignored) {
            $this->flushSession();
            $this->assertSame($actionGame->id, $this->draw(['genre' => 'action'])['game']['id']);
        }
    }

    public function test_the_budget_filter_uses_the_paid_price_with_an_inclusive_bound(): void
    {
        // 30 € avec 50 % : 15 € payés. 10 € pile entre dans le budget de 10 €.
        $exactly = $this->game([], [10]);
        $promoted = $this->game([], [[30, 50]]);
        $justOver = $this->game([], [10.01]);
        $this->game([], [20.01]);

        // Un seul jeu respecte 10 € : il revient même quand la liste repart.
        foreach (range(1, 2) as $ignored) {
            $this->assertSame($exactly->id, $this->draw(['budget' => 10])['game']['id']);
        }

        $this->flushSession();
        $ids = [];
        foreach (range(1, 3) as $ignored) {
            $ids[] = $this->draw(['budget' => 20])['game']['id'];
        }
        $this->assertEqualsCanonicalizing([$exactly->id, $promoted->id, $justOver->id], $ids);
    }

    public function test_the_discount_filter_keeps_games_beaten_by_an_offer(): void
    {
        $discounted = $this->game(['initial_price' => 30], [[30, 20]]);
        $this->game(['initial_price' => 30], [30]);
        $this->game(['initial_price' => 30], [35]);
        $this->game(['initial_price' => null], [[30, 50]]);

        foreach (range(1, 4) as $ignored) {
            $this->flushSession();
            $this->assertSame($discounted->id, $this->draw(['discounted' => 1])['game']['id']);
        }
    }

    public function test_filters_combine(): void
    {
        $action = $this->genre('Action');
        $match = $this->game(['initial_price' => 30], [[20, 10]]);
        $match->types()->attach($action);
        $tooExpensive = $this->game(['initial_price' => 60], [[40, 10]]);
        $tooExpensive->types()->attach($action);
        $this->game(['initial_price' => 30], [[20, 10]]);

        $this->assertSame(
            $match->id,
            $this->draw(['genre' => 'action', 'budget' => 20, 'discounted' => 1])['game']['id'],
        );
    }

    public function test_a_game_is_not_drawn_twice_while_others_remain(): void
    {
        $games = collect(range(1, 5))->map(fn () => $this->game());

        $drawn = [];
        foreach ($games as $ignored) {
            $response = $this->draw();
            $this->assertFalse($response['reset']);
            $drawn[] = $response['game']['id'];
        }

        $this->assertEqualsCanonicalizing($games->pluck('id')->all(), $drawn);
        $this->assertSame($drawn, session('surprise.seen'));
    }

    public function test_when_everything_was_seen_the_list_restarts_and_the_user_is_told(): void
    {
        $games = collect(range(1, 3))->map(fn () => $this->game());
        foreach ($games as $ignored) {
            $this->draw();
        }

        $response = $this->draw();

        $this->assertTrue($response['reset']);
        $this->assertSame('Tu as tout vu ! On repart de zéro.', $response['message']);
        $this->assertContains($response['game']['id'], $games->pluck('id')->all());
        // La liste repart de zéro avec le jeu qui vient d'être tiré.
        $this->assertSame([$response['game']['id']], session('surprise.seen'));

        $next = $this->draw();
        $this->assertFalse($next['reset']);
        $this->assertNotSame($response['game']['id'], $next['game']['id']);
    }

    public function test_seen_games_only_count_against_the_current_filters(): void
    {
        $action = $this->genre('Action');
        $first = $this->game();
        $first->types()->attach($action);
        $second = $this->game();

        $this->withSession(['surprise.seen' => [$first->id]]);

        // Sans filtre, le seul jeu non vu est le second.
        $this->assertSame($second->id, $this->draw()['game']['id']);
        // Avec le genre, tout ce qui correspond a été vu : la liste repart.
        $response = $this->draw(['genre' => 'action']);
        $this->assertSame($first->id, $response['game']['id']);
        $this->assertTrue($response['reset']);
        // Le second, hors filtre, reste vu ; le premier vient d'être retiré.
        $this->assertSame([$second->id, $first->id], session('surprise.seen'));
    }

    public function test_a_reset_under_a_filter_keeps_games_seen_outside_of_it(): void
    {
        $rpg = $this->genre('RPG');
        $action = $this->genre('Action');
        $inRpg = $this->game();
        $inRpg->types()->attach($rpg);
        $inAction = $this->game();
        $inAction->types()->attach($action);
        $unseen = $this->game();

        $this->withSession(['surprise.seen' => [$inRpg->id, $inAction->id]]);

        // Tous les RPG ont été vus : la remise à zéro ne concerne qu'eux.
        $response = $this->draw(['genre' => 'rpg']);
        $this->assertTrue($response['reset']);
        $this->assertSame($inRpg->id, $response['game']['id']);
        $this->assertSame([$inAction->id, $inRpg->id], session('surprise.seen'));

        // Filtre retiré : le jeu d'action déjà vu reste exclu.
        $next = $this->draw();
        $this->assertFalse($next['reset']);
        $this->assertSame($unseen->id, $next['game']['id']);
        $this->assertSame([$inAction->id, $inRpg->id, $unseen->id], session('surprise.seen'));
    }

    public function test_a_single_matching_game_is_drawn_again_with_a_reset_each_time(): void
    {
        $only = $this->game();
        $this->game([], [50]);

        $first = $this->draw(['budget' => 10]);
        $this->assertSame($only->id, $first['game']['id']);
        $this->assertFalse($first['reset']);

        foreach (range(1, 3) as $ignored) {
            $again = $this->draw(['budget' => 10]);
            $this->assertSame($only->id, $again['game']['id']);
            $this->assertTrue($again['reset']);
            $this->assertSame([$only->id], session('surprise.seen'));
        }
    }

    public function test_a_budget_of_thirty_alone_keeps_games_up_to_thirty(): void
    {
        $cheap = $this->game([], [5]);
        $exactly = $this->game([], [30]);
        $promoted = $this->game([], [[55, 50]]);
        $this->game([], [30.01]);
        $this->game([], [[100, 10]]);

        $ids = [];
        foreach (range(1, 3) as $ignored) {
            $ids[] = $this->draw(['budget' => 30])['game']['id'];
        }

        $this->assertEqualsCanonicalizing([$cheap->id, $exactly->id, $promoted->id], $ids);
    }

    public function test_a_tampered_session_list_is_ignored(): void
    {
        $game = $this->game();

        $this->withSession(['surprise.seen' => ['abc', 1.5, null, [$game->id], (string) $game->id, true]]);
        $this->assertSame($game->id, $this->draw()['game']['id']);
        $this->assertSame([$game->id], session('surprise.seen'));

        $this->withSession(['surprise.seen' => 'pas une liste']);
        $response = $this->draw();
        $this->assertSame($game->id, $response['game']['id']);
        $this->assertFalse($response['reset']);
    }

    public function test_the_launcher_filter_only_draws_games_with_an_offer_on_it(): void
    {
        $onGog = $this->game([], []);
        GamesKeys::factory()->onLauncher(Launcher::GOG)->create(['game_id' => $onGog->id, 'price' => 10]);
        $both = $this->game([], []);
        GamesKeys::factory()->create(['game_id' => $both->id, 'price' => 10]);
        GamesKeys::factory()->onLauncher(Launcher::GOG)->create(['game_id' => $both->id, 'price' => 20]);
        $this->game();
        $soldOnGog = $this->game([], []);
        GamesKeys::factory()->onLauncher(Launcher::GOG)->sold()->create(['game_id' => $soldOnGog->id, 'price' => 5]);

        $ids = [];
        foreach (range(1, 2) as $ignored) {
            $ids[] = $this->draw(['launcher' => 'gog'])['game']['id'];
        }

        $this->assertEqualsCanonicalizing([$onGog->id, $both->id], $ids);
    }

    public function test_the_offer_and_prices_follow_the_chosen_launcher(): void
    {
        $game = $this->game([], []);
        $steam = GamesKeys::factory()->create(['game_id' => $game->id, 'price' => 8]);
        $gog = GamesKeys::factory()->onLauncher(Launcher::GOG)->create(['game_id' => $game->id, 'price' => 20]);
        GamesKeys::factory()->onLauncher(Launcher::GOG)->create(['game_id' => $game->id, 'price' => 25]);

        $any = $this->draw()['game'];
        $this->assertSame($steam->id, $any['offer_id']);
        $this->assertSame('Steam', $any['launcher_label']);
        $this->assertSame(3, $any['available_keys_count']);

        $this->flushSession();
        $onGog = $this->draw(['launcher' => 'gog'])['game'];
        $this->assertSame($gog->id, $onGog['offer_id']);
        $this->assertSame('GOG', $onGog['launcher_label']);
        $this->assertEquals(20.0, $onGog['lowest_key_price']);
        $this->assertSame(2, $onGog['available_keys_count']);
    }

    public function test_the_budget_compares_the_prices_of_the_chosen_launcher(): void
    {
        $game = $this->game([], []);
        GamesKeys::factory()->create(['game_id' => $game->id, 'price' => 5]);
        GamesKeys::factory()->onLauncher(Launcher::EPIC)->create(['game_id' => $game->id, 'price' => 25]);

        $this->assertSame($game->id, $this->draw(['budget' => 10])['game']['id']);
        $this->assertSame($game->id, $this->draw(['budget' => 10, 'launcher' => 'steam'])['game']['id']);
        $this->assertNull($this->draw(['budget' => 10, 'launcher' => 'epic'])['game']);
        $this->assertSame($game->id, $this->draw(['budget' => 30, 'launcher' => 'epic'])['game']['id']);
    }

    public function test_the_launcher_is_case_insensitive_and_listed_on_the_page(): void
    {
        $game = $this->game([], []);
        GamesKeys::factory()->onLauncher(Launcher::UBISOFT)->create(['game_id' => $game->id, 'price' => 5]);

        $this->assertSame($game->id, $this->draw(['launcher' => 'UBISOFT'])['game']['id']);

        $this->get(route('surprise.index'))
            ->assertInertia(fn (Assert $page) => $page->where('launchers', Launcher::options()));
    }

    public function test_without_any_matching_game_a_message_is_returned(): void
    {
        $this->game([], []);
        $this->genre('Action');

        $response = $this->draw();

        $this->assertNull($response['game']);
        $this->assertFalse($response['reset']);
        $this->assertSame('Aucun jeu ne correspond, élargis tes filtres.', $response['message']);

        $this->game([], [50]);
        $this->assertSame(
            'Aucun jeu ne correspond, élargis tes filtres.',
            $this->draw(['budget' => 10])['message'],
        );
    }

    public function test_an_empty_result_keeps_the_seen_list(): void
    {
        $game = $this->game();
        $this->draw();

        $this->assertNull($this->draw(['budget' => 10, 'discounted' => 1])['game']);
        $this->assertSame([$game->id], session('surprise.seen'));
    }

    public function test_the_draw_picks_one_row_in_sql_without_loading_the_catalog(): void
    {
        foreach (range(1, 15) as $ignored) {
            $this->game();
        }

        DB::enableQueryLog();
        $this->draw();
        $queries = collect(DB::getQueryLog())->pluck('query')->map(fn (string $sql) => strtolower($sql));

        $pick = $queries->first(fn (string $sql) => str_contains($sql, 'from "games"') || str_contains($sql, 'from `games`'));
        $this->assertNotNull($pick);
        $this->assertMatchesRegularExpression('/order by (random\(\)|rand\(\))/', $pick);
        $this->assertStringContainsString('limit 1', $pick);
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string}>
     */
    public static function invalidFilters(): array
    {
        return [
            'budget hors liste' => [['budget' => 15], 'budget'],
            'budget texte' => [['budget' => 'cher'], 'budget'],
            'budget négatif' => [['budget' => -10], 'budget'],
            'genre inconnu' => [['genre' => 'inconnu'], 'genre'],
            'genre en tableau' => [['genre' => ['action']], 'genre'],
            'launcher inconnu' => [['launcher' => 'origin'], 'launcher'],
            'launcher en tableau' => [['launcher' => ['steam']], 'launcher'],
            'promotion invalide' => [['discounted' => 0], 'discounted'],
        ];
    }

    /**
     * @param  array<string, mixed>  $query
     */
    #[DataProvider('invalidFilters')]
    public function test_invalid_filters_are_refused_in_french(array $query, string $field): void
    {
        $this->genre('Action');
        $this->game();

        $this->getJson(route('surprise.draw', $query))
            ->assertStatus(422)
            ->assertJsonValidationErrors($field);
    }

    public function test_valid_filters_are_accepted_and_the_genre_is_case_insensitive(): void
    {
        $action = $this->genre('Action');
        $game = $this->game();
        $game->types()->attach($action);

        foreach ([10, 20, 30] as $budget) {
            $this->flushSession();
            $this->assertSame($game->id, $this->draw(['budget' => $budget, 'genre' => 'ACTION'])['game']['id']);
        }
    }

    public function test_the_draw_is_limited_to_thirty_per_minute(): void
    {
        $this->game();

        foreach (range(1, 30) as $ignored) {
            $this->getJson(route('surprise.draw'))->assertOk();
        }

        $this->getJson(route('surprise.draw'))->assertStatus(429);
    }

    public function test_the_draw_is_public(): void
    {
        $this->game();

        $this->assertNotNull($this->draw()['game']);
    }
}
