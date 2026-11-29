<?php

namespace Tests\Feature;

use App\Enums\Launcher;
use App\Http\Requests\CatalogRequest;
use App\Models\Games;
use App\Models\GamesKeys;
use App\Models\GameType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class GameCatalogFiltersTest extends TestCase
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
    private function game(array $attributes = [], array $prices = []): Games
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
     * @return list<int>
     */
    private function ids(array $query = []): array
    {
        $ids = [];

        $this->get(route('games.index', $query))
            ->assertOk()
            ->assertInertia(function (Assert $page) use (&$ids): void {
                $page->component('Games/Index');
                $ids = array_column($page->toArray()['props']['games']['data'], 'id');
            });

        return $ids;
    }

    private function key(Games $game, Launcher $launcher, float $price, array $attributes = []): GamesKeys
    {
        return GamesKeys::factory()->onLauncher($launcher)->create(['game_id' => $game->id, 'price' => $price, ...$attributes]);
    }

    public function test_search_ignores_case_escapes_wildcards_and_blank_means_no_search(): void
    {
        $portal = $this->game(['name' => 'Portal 2']);
        $this->game(['name' => 'Half-Life']);
        $percent = $this->game(['name' => '100% Orange Juice']);
        $this->game(['name' => '1000 Orange Juice']);

        $this->assertSame([$portal->id], $this->ids(['search' => '  pORTal ']));
        $this->assertSame([$percent->id], $this->ids(['search' => '100%']));
        $this->assertCount(4, $this->ids(['search' => '    ']));
    }

    public function test_genres_keep_games_having_at_least_one_of_them(): void
    {
        [$action, $rpg, $sport] = [$this->genre('Action'), $this->genre('RPG'), $this->genre('Sport')];
        $actionGame = $this->game();
        $actionGame->types()->attach($action);
        $rpgGame = $this->game();
        $rpgGame->types()->attach([$rpg->id, $action->id]);
        $this->game()->types()->attach($sport);
        $this->game();

        $this->assertSame([$actionGame->id, $rpgGame->id], $this->ids(['genres' => ['action', 'rpg']]));
        $this->assertSame([$rpgGame->id], $this->ids(['genres' => ['RPG']]));
    }

    public function test_price_filter_uses_the_lowest_price_after_promotion_with_inclusive_bounds(): void
    {
        $cheap = $this->game([], [10, 40]);
        $middle = $this->game([], [20]);
        $expensive = $this->game([], [30]);
        $promoted = $this->game([], [[40, 75]]); // 10 € payés
        $withoutOffer = $this->game();

        $this->assertSame([$middle->id], $this->ids(['price_min' => 15, 'price_max' => 25]));
        $this->assertSame([$cheap->id, $middle->id, $promoted->id], $this->ids(['price_max' => 20]));
        $this->assertSame([$middle->id, $expensive->id], $this->ids(['price_min' => '20.00']));
        // Un jeu sans offre ne passe jamais un filtre de prix.
        $this->assertNotContains($withoutOffer->id, $this->ids(['price_min' => 0]));
    }

    public function test_stock_and_discount_filters_only_count_keys_on_sale(): void
    {
        $suspended = User::factory()->seller()->suspended()->create();
        $anonymized = User::factory()->seller()->create(['anonymized_at' => now()]);
        $game = $this->game(['initial_price' => 50]);
        GamesKeys::factory()->reserved()->create(['game_id' => $game->id, 'price' => 1]);
        GamesKeys::factory()->sold()->create(['game_id' => $game->id, 'price' => 1]);
        GamesKeys::factory()->forSeller($suspended)->create(['game_id' => $game->id, 'price' => 1]);
        GamesKeys::factory()->forSeller($anonymized)->create(['game_id' => $game->id, 'price' => 1]);
        GamesKeys::factory()->create(['game_id' => $game->id, 'price' => null]);

        $this->assertSame([], $this->ids(['in_stock' => 1]));
        $this->assertSame([], $this->ids(['price_max' => 9999.99]));
        $this->assertSame([], $this->ids(['discounted' => 1]));

        GamesKeys::factory()->forSeller(User::factory()->seller()->create())
            ->create(['game_id' => $game->id, 'price' => 40]);
        // Pas de remise : prix égal au prix initial, ou pas de prix initial.
        $this->game(['initial_price' => 20], [20]);
        $this->game(['initial_price' => null], [5]);

        $this->assertSame([$game->id], $this->ids(['in_stock' => 1, 'price_min' => 40, 'price_max' => 40, 'discounted' => 1]));
        $this->assertSame([], $this->ids(['price_max' => 39.99, 'discounted' => 1]));
    }

    public function test_launcher_filter_is_an_or_on_keys_on_sale_and_combines_with_the_other_filters(): void
    {
        $action = $this->genre('Action');
        $steamCheap = $this->game(['name' => 'Space One', 'initial_price' => 40]);
        $steamCheap->types()->attach($action);
        $this->key($steamCheap, Launcher::STEAM, 5);
        $this->key($steamCheap, Launcher::GOG, 30);
        $gogCheap = $this->game(['name' => 'Space Two', 'initial_price' => 40]);
        $gogCheap->types()->attach($action);
        $this->key($gogCheap, Launcher::GOG, 10);
        $this->key($this->game(['name' => 'Reserved']), Launcher::GOG, 5, ['status' => 'reserved']);
        $this->game();

        $this->assertSame([$steamCheap->id, $gogCheap->id], $this->ids(['launchers' => ['gog']]));
        $this->assertSame([$steamCheap->id, $gogCheap->id], $this->ids(['launchers' => ['gog', 'steam']]));
        $this->assertSame([], $this->ids(['launchers' => ['ea', 'ubisoft']]));
        // Le prix suit le launcher choisi : sur GOG, Space One coûte 30 €.
        $this->assertSame(
            [$gogCheap->id],
            $this->ids(['launchers' => ['gog'], 'price_max' => 20, 'genres' => ['action'], 'search' => 'space', 'in_stock' => 1, 'discounted' => 1]),
        );
    }

    public function test_sorts_by_name_price_discount_and_newest(): void
    {
        $zelda = $this->game(['name' => 'Zelda', 'initial_price' => 100, 'created_at' => now()->subDays(3)], [90]);
        $alien = $this->game(['name' => 'alien', 'initial_price' => 8, 'created_at' => now()], [4]);
        $none = $this->game(['name' => 'Braid', 'created_at' => now()->subDay()]);
        $mid = $this->game(['name' => 'Celeste', 'initial_price' => 40, 'created_at' => now()->subDays(2)], [30]);

        $this->assertSame([$alien->id, $none->id, $mid->id, $zelda->id], $this->ids(['sort' => 'name_asc']));
        $this->assertSame([$zelda->id, $mid->id, $none->id, $alien->id], $this->ids(['sort' => 'name_desc']));
        // Les jeux sans offre passent toujours en dernier.
        $this->assertSame([$alien->id, $mid->id, $zelda->id, $none->id], $this->ids(['sort' => 'price_asc']));
        $this->assertSame([$zelda->id, $mid->id, $alien->id, $none->id], $this->ids(['sort' => 'price_desc']));
        $this->assertSame([$alien->id, $mid->id, $zelda->id, $none->id], $this->ids(['sort' => 'discount_desc']));
        $this->assertSame([$alien->id, $none->id, $mid->id, $zelda->id], $this->ids(['sort' => 'newest']));
    }

    public function test_ties_are_broken_by_id_so_pages_neither_repeat_nor_skip_games(): void
    {
        $games = collect(range(1, 25))->map(fn () => $this->game(['name' => 'Same', 'initial_price' => 20], [10]));
        $expected = $games->pluck('id')->all();

        foreach ([null, ...CatalogRequest::SORTS] as $sort) {
            $seen = [];
            foreach ([1, 2, 3] as $page) {
                $seen = [...$seen, ...$this->ids(['sort' => $sort, 'page' => $page])];
            }

            sort($seen);
            $this->assertSame($expected, $seen, "Tri {$sort}");
        }
    }

    public function test_pagination_serves_twelve_games_and_links_carry_the_normalized_filters_only(): void
    {
        $action = $this->genre('Action');
        foreach (range(1, 13) as $i) {
            $this->game(['initial_price' => 50], [10])->types()->attach($action);
        }

        $this->get(route('games.index', ['genres' => ['ACTION'], 'price_max' => '20.00', 'in_stock' => 1, 'foo' => 'bar']))
            ->assertOk()
            ->assertInertia(function (Assert $page): void {
                $page->where('games.per_page', 12)->where('games.total', 13)->has('games.data', 12);
                parse_str((string) parse_url($page->toArray()['props']['games']['next_page_url'], PHP_URL_QUERY), $query);

                $this->assertSame(['genres' => ['action'], 'price_max' => '20', 'in_stock' => '1', 'page' => '2'], $query);
            });

        $this->get(route('games.index', ['page' => 5]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('games.data', 0));
    }

    public function test_cards_and_price_bounds_follow_the_launcher_filter(): void
    {
        $game = $this->game();
        $this->key($game, Launcher::GOG, 30);
        $this->key($game, Launcher::STEAM, 5);
        $this->key($game, Launcher::EA, 1, ['status' => 'reserved']);
        $this->key($this->game(), Launcher::STEAM, 8);

        $this->get(route('games.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('games.data.0.available_keys_count', 2)
                ->where('games.data.0.launchers', [['value' => 'steam', 'label' => 'Steam'], ['value' => 'gog', 'label' => 'GOG']])
                ->where('price_bounds', fn ($bounds): bool => (float) $bounds['min'] === 5.0 && (float) $bounds['max'] === 8.0));

        $this->get(route('games.index', ['launchers' => ['gog']]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('games.data.0.available_keys_count', 1)
                ->where('price_bounds', fn ($bounds): bool => (float) $bounds['min'] === 30.0 && (float) $bounds['max'] === 30.0));
    }

    public function test_invalid_values_redirect_to_the_catalog_without_parameters(): void
    {
        $this->genre('Action');
        $cases = [
            [['sort' => 'random'], 'Ce tri n\'existe pas.'],
            [['price_max' => 'abc'], 'Le prix doit être un nombre de 0 à 9 999,99 €, avec deux décimales au plus.'],
            [['price_min' => '30', 'price_max' => '20'], 'Le prix minimum doit être inférieur ou égal au prix maximum.'],
            [['genres' => ['nope']], 'Un des genres choisis n\'existe pas.'],
            [['launchers' => ['battlenet']], 'Un des launchers choisis n\'existe pas.'],
            [['page' => '0'], 'Le numéro de page doit être un entier de 1 à 100 000.'],
        ];

        foreach ($cases as [$query, $message]) {
            $this->get(route('games.index', $query))
                ->assertRedirect(route('games.index'))
                ->assertSessionHas('error', $message);
        }
    }
}
