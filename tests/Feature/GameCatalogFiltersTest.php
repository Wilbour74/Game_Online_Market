<?php

namespace Tests\Feature;

use App\Http\Requests\CatalogRequest;
use App\Models\Games;
use App\Models\GamesKeys;
use App\Models\GameType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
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

    public function test_without_parameters_every_game_is_listed_by_id(): void
    {
        $withoutOffer = $this->game();
        $withOffer = $this->game([], [20]);

        $this->assertSame([$withoutOffer->id, $withOffer->id], $this->ids());
    }

    public function test_search_matches_part_of_the_name_ignoring_case(): void
    {
        $portal = $this->game(['name' => 'Portal 2']);
        $this->game(['name' => 'Half-Life']);

        $this->assertSame([$portal->id], $this->ids(['search' => '  pORTal ']));
    }

    public function test_search_escapes_like_wildcards(): void
    {
        $percent = $this->game(['name' => '100% Orange Juice']);
        $this->game(['name' => '1000 Orange Juice']);

        $this->assertSame([$percent->id], $this->ids(['search' => '100%']));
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
        $this->assertSame([$rpgGame->id], $this->ids(['genres' => ['rpg']]));
    }

    public function test_price_range_uses_the_lowest_paid_price_with_inclusive_bounds(): void
    {
        $cheap = $this->game([], [10, 40]);
        $middle = $this->game([], [20]);
        $expensive = $this->game([], [30]);
        $this->game();

        $this->assertSame([$middle->id], $this->ids(['price_min' => 15, 'price_max' => 25]));
        $this->assertSame([$cheap->id, $middle->id], $this->ids(['price_max' => 20]));
        $this->assertSame([$middle->id, $expensive->id], $this->ids(['price_min' => '20.00']));
    }

    public function test_price_filter_uses_the_price_after_promotion(): void
    {
        // 30 € avec 50 % de promotion : 15 € payés.
        $promoted = $this->game([], [[30, 50]]);
        $this->game([], [16]);

        $this->assertSame([$promoted->id], $this->ids(['price_max' => 15]));
    }

    public function test_a_game_without_offer_never_passes_a_price_filter(): void
    {
        $this->game();
        $withOffer = $this->game([], [5]);

        $this->assertSame([$withOffer->id], $this->ids(['price_min' => 0]));
        $this->assertSame([$withOffer->id], $this->ids(['price_max' => 9999.99]));
    }

    public function test_in_stock_keeps_games_with_a_key_on_sale(): void
    {
        $this->game();
        $inStock = $this->game([], [12]);

        $this->assertSame([$inStock->id], $this->ids(['in_stock' => 1]));
    }

    public function test_discounted_keeps_games_whose_lowest_price_beats_the_initial_price(): void
    {
        $discounted = $this->game(['initial_price' => 20], [[20, 10]]);
        $this->game(['initial_price' => 20], [20]);
        $this->game(['initial_price' => 20], [25]);
        $this->game(['initial_price' => null], [5]);
        $this->game(['initial_price' => 20]);

        $this->assertSame([$discounted->id], $this->ids(['discounted' => 1]));
    }

    public function test_keys_not_on_sale_count_in_no_filter(): void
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

        // Une clé en vente d'un vendeur actif : seule elle compte.
        GamesKeys::factory()->forSeller(User::factory()->seller()->create())
            ->create(['game_id' => $game->id, 'price' => 40]);

        $this->assertSame([$game->id], $this->ids(['in_stock' => 1, 'price_min' => 40, 'price_max' => 40, 'discounted' => 1]));
        $this->assertSame([], $this->ids(['price_max' => 39.99]));

        $this->get(route('games.index'))->assertInertia(fn (Assert $page) => $page
            ->where('games.data.0.available_keys_count', 1)
            ->where('games.data.0.lowest_key_price', fn ($price): bool => (float) $price === 40.0));
    }

    public function test_every_filter_combines_with_and(): void
    {
        $action = $this->genre('Action');
        $match = $this->game(['name' => 'Space Action', 'initial_price' => 40], [30]);
        $match->types()->attach($action);
        // Chaque jeu ci-dessous rate exactement un critère.
        $this->game(['name' => 'Ground Action', 'initial_price' => 40], [30])->types()->attach($action);
        $this->game(['name' => 'Space Racer', 'initial_price' => 40], [30]);
        $this->game(['name' => 'Space Cheap', 'initial_price' => 40], [5])->types()->attach($action);
        $this->game(['name' => 'Space Full', 'initial_price' => 30], [30])->types()->attach($action);
        $this->game(['name' => 'Space Empty', 'initial_price' => 40])->types()->attach($action);

        $this->assertSame([$match->id], $this->ids([
            'search' => 'space',
            'genres' => ['action'],
            'price_min' => 10,
            'price_max' => 35,
            'in_stock' => 1,
            'discounted' => 1,
        ]));
    }

    public function test_sort_by_name_in_both_directions(): void
    {
        $b = $this->game(['name' => 'Braid']);
        $a = $this->game(['name' => 'Antichamber']);
        $c = $this->game(['name' => 'Celeste']);

        $this->assertSame([$a->id, $b->id, $c->id], $this->ids(['sort' => 'name_asc']));
        $this->assertSame([$c->id, $b->id, $a->id], $this->ids(['sort' => 'name_desc']));
    }

    public function test_sort_by_price_puts_games_without_offer_last_in_both_directions(): void
    {
        $none = $this->game();
        $high = $this->game([], [50]);
        $low = $this->game([], [[40, 75]]);
        $otherNone = $this->game();
        $middle = $this->game([], [20]);

        $this->assertSame([$low->id, $middle->id, $high->id, $none->id, $otherNone->id], $this->ids(['sort' => 'price_asc']));
        $this->assertSame([$high->id, $middle->id, $low->id, $none->id, $otherNone->id], $this->ids(['sort' => 'price_desc']));
    }

    public function test_sort_by_relative_discount_puts_games_without_discount_last(): void
    {
        $noInitialPrice = $this->game(['initial_price' => null], [5]);
        $tenPercent = $this->game(['initial_price' => 100], [90]);
        $noOffer = $this->game(['initial_price' => 10]);
        // 4 € de moins que l'autre en valeur, mais 50 % : la plus forte réduction relative.
        $half = $this->game(['initial_price' => 8], [4]);
        $quarter = $this->game(['initial_price' => 40], [30]);

        $this->assertSame(
            [$half->id, $quarter->id, $tenPercent->id, $noInitialPrice->id, $noOffer->id],
            $this->ids(['sort' => 'discount_desc']),
        );
    }

    public function test_sort_by_newest(): void
    {
        $old = $this->game(['created_at' => now()->subDays(3)]);
        $recent = $this->game(['created_at' => now()]);
        $middle = $this->game(['created_at' => now()->subDay()]);

        $this->assertSame([$recent->id, $middle->id, $old->id], $this->ids(['sort' => 'newest']));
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

    public function test_pagination_serves_twelve_games_and_keeps_the_filters_in_its_links(): void
    {
        foreach (range(1, 13) as $i) {
            $this->game(['name' => "Portal {$i}"], [10]);
        }
        $this->game(['name' => 'Other'], [10]);

        $this->get(route('games.index', ['search' => 'portal', 'sort' => 'price_asc', 'unknown' => 'x']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('games.per_page', 12)
                ->where('games.total', 13)
                ->has('games.data', 12)
                ->where('games.next_page_url', fn (string $url): bool => str_contains($url, 'search=portal')
                    && str_contains($url, 'sort=price_asc')
                    && str_contains($url, 'page=2'))
                ->where('games.links.2.url', fn (string $url): bool => str_contains($url, 'search=portal'))
                ->where('games.next_page_url', fn (string $url): bool => ! str_contains($url, 'unknown')));
    }

    public function test_pagination_links_carry_the_normalized_filters_only(): void
    {
        $action = $this->genre('Action');
        foreach (range(1, 13) as $i) {
            $this->game(['initial_price' => 50], [10])->types()->attach($action);
        }

        $this->get(route('games.index', ['genres' => ['ACTION'], 'price_max' => '20.00', 'in_stock' => 1, 'discounted' => 1, 'foo' => 'bar']))
            ->assertOk()
            ->assertInertia(function (Assert $page): void {
                parse_str((string) parse_url($page->toArray()['props']['games']['next_page_url'], PHP_URL_QUERY), $query);

                $this->assertSame([
                    'genres' => ['action'],
                    'price_max' => '20',
                    'in_stock' => '1',
                    'discounted' => '1',
                    'page' => '2',
                ], $query);
            });
    }

    public function test_a_page_past_the_last_one_is_an_empty_page(): void
    {
        $this->game();

        $this->get(route('games.index', ['page' => 5]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('games.current_page', 5)
                ->has('games.data', 0));
    }

    public function test_unknown_parameters_are_ignored(): void
    {
        $game = $this->game();

        $this->assertSame([$game->id], $this->ids(['foo' => 'bar', 'genres_x' => ['a']]));
    }

    public function test_recommended_names_show_only_those_games_sorted_by_name(): void
    {
        $zelda = $this->game(['name' => 'Zelda']);
        $hades = $this->game(['name' => 'Hades']);
        $this->game(['name' => 'Celeste']);

        $this->assertSame(
            [$hades->id, $zelda->id],
            $this->ids(['names' => ['Zelda', 'Hades', 'Inconnu'], 'sort' => 'name_asc']),
        );
    }

    public function test_props_describe_the_filters(): void
    {
        // Créés hors de l'ordre alphabétique, pour vérifier le tri par nom.
        [$rpg, $action] = [$this->genre('RPG'), $this->genre('Action')];
        $this->genre('Unused');
        $this->game(['initial_price' => 30], [[30, 50], 25])->types()->attach([$action->id, $rpg->id]);
        $this->game([], [42.5]);
        $this->game();

        $this->get(route('games.index', ['search' => ' zelda ', 'genres' => ['rpg'], 'price_max' => '20', 'in_stock' => 1, 'sort' => 'newest']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters', [
                    'search' => 'zelda',
                    'genres' => ['rpg'],
                    'names' => [],
                    'price_min' => null,
                    'price_max' => 20,
                    'in_stock' => true,
                    'discounted' => false,
                    'sort' => 'newest',
                ])
                ->where('genres', [
                    ['slug' => 'action', 'name' => 'Action'],
                    ['slug' => 'rpg', 'name' => 'RPG'],
                ])
                ->where('can_filter_discount', true)
                ->where('price_bounds', ['min' => 15, 'max' => 42.5]));
    }

    public function test_default_props_without_any_offer_or_initial_price(): void
    {
        $this->game(['initial_price' => null]);

        $this->get(route('games.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters', [
                    'search' => null,
                    'genres' => [],
                    'names' => [],
                    'price_min' => null,
                    'price_max' => null,
                    'in_stock' => false,
                    'discounted' => false,
                    'sort' => null,
                ])
                ->where('genres', [])
                ->where('can_filter_discount', false)
                ->where('price_bounds', ['min' => null, 'max' => null]));
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string}>
     */
    public static function invalidQueries(): array
    {
        return [
            'tri inconnu' => [['sort' => 'random'], 'Ce tri n\'existe pas.'],
            'prix négatif' => [['price_min' => '-1'], 'Le prix doit être un nombre de 0 à 9 999,99 €, avec deux décimales au plus.'],
            'prix non numérique' => [['price_max' => 'abc'], 'Le prix doit être un nombre de 0 à 9 999,99 €, avec deux décimales au plus.'],
            'prix trop élevé' => [['price_max' => '10000'], 'Le prix doit être un nombre de 0 à 9 999,99 €, avec deux décimales au plus.'],
            'trois décimales' => [['price_min' => '1.234'], 'Le prix doit être un nombre de 0 à 9 999,99 €, avec deux décimales au plus.'],
            'bornes inversées' => [['price_min' => '30', 'price_max' => '20'], 'Le prix minimum doit être inférieur ou égal au prix maximum.'],
            'genre inexistant' => [['genres' => ['nope']], 'Un des genres choisis n\'existe pas.'],
            'genres hors liste' => [['genres' => 'action'], 'Les genres choisis sont invalides.'],
            'genre en double' => [['genres' => ['action', 'Action']], 'Un genre est choisi deux fois.'],
            'en stock à 0' => [['in_stock' => '0'], 'Le filtre « En stock » est invalide.'],
            'en stock à true' => [['in_stock' => 'true'], 'Le filtre « En stock » est invalide.'],
            'réduction à 2' => [['discounted' => '2'], 'Le filtre « En réduction » est invalide.'],
            'recherche trop longue' => [['search' => str_repeat('a', 256)], 'La recherche ne doit pas dépasser 255 caractères.'],
            'page nulle' => [['page' => '0'], 'Le numéro de page doit être un entier de 1 à 100 000.'],
            'page non numérique' => [['page' => 'abc'], 'Le numéro de page doit être un entier de 1 à 100 000.'],
            'page énorme' => [['page' => '9223372036854775807'], 'Le numéro de page doit être un entier de 1 à 100 000.'],
        ];
    }

    /**
     * @param  array<string, mixed>  $query
     */
    #[DataProvider('invalidQueries')]
    public function test_an_invalid_value_redirects_to_the_catalog_without_parameters(array $query, string $message): void
    {
        $this->genre('Action');

        $this->get(route('games.index', $query))
            ->assertRedirect(route('games.index'))
            ->assertSessionHas('error', $message);
    }

    public function test_more_than_twenty_existing_genres_are_refused(): void
    {
        $genres = collect(range(1, 21))->map(fn (int $i): GameType => $this->genre("Genre {$i}"));
        // Seuls les genres qui ont un jeu sont acceptés.
        $this->game()->types()->attach($genres->pluck('id'));
        $slugs = $genres->pluck('slug')->all();

        $this->get(route('games.index', ['genres' => array_slice($slugs, 0, 20)]))->assertOk();

        $this->get(route('games.index', ['genres' => $slugs]))
            ->assertRedirect(route('games.index'))
            ->assertSessionHas('error', 'Vous pouvez choisir 20 genres au plus.');
    }

    public function test_genre_slugs_ignore_case_and_come_back_canonical(): void
    {
        $genre = $this->genre('Genre 1');
        $game = $this->game();
        $game->types()->attach($genre);
        $this->game();

        $this->get(route('games.index', ['genres' => ['GENRE-1']]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.genres', ['genre-1'])
                ->has('games.data', 1)
                ->where('games.data.0.id', $game->id));
    }

    public function test_a_genre_without_any_game_is_refused_like_an_unknown_one(): void
    {
        $this->genre('Vide');
        $this->game();

        $this->get(route('games.index', ['genres' => ['vide']]))
            ->assertRedirect(route('games.index'))
            ->assertSessionHas('error');
    }

    public function test_a_negative_zero_price_comes_back_as_zero(): void
    {
        $this->game([], [5]);

        $this->get(route('games.index', ['price_min' => '-0']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.price_min', 0)
                ->where('games.first_page_url', fn (string $url): bool => ! str_contains($url, '-0')));
    }

    public function test_a_search_made_of_spaces_only_is_no_search(): void
    {
        $games = [$this->game(['name' => 'Portal']), $this->game(['name' => 'Braid'])];

        $this->get(route('games.index', ['search' => '    ']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.search', null)
                ->where('games.total', 2));

        $this->assertSame(array_map(fn (Games $game): int => $game->id, $games), $this->ids(['search' => '   ']));
    }

    public function test_sort_by_name_ignores_case_and_breaks_ties_by_id(): void
    {
        $zelda = $this->game(['name' => 'Zelda']);
        $alien = $this->game(['name' => 'alien']);
        $braid = $this->game(['name' => 'Braid']);
        $otherAlien = $this->game(['name' => 'Alien']);

        $this->assertSame([$alien->id, $otherAlien->id, $braid->id, $zelda->id], $this->ids(['sort' => 'name_asc']));
        $this->assertSame([$zelda->id, $braid->id, $alien->id, $otherAlien->id], $this->ids(['sort' => 'name_desc']));
    }

    public function test_discount_filter_and_sort_are_ignored_without_any_initial_price(): void
    {
        $withOffer = $this->game(['initial_price' => null], [10]);
        $withoutOffer = $this->game(['initial_price' => null]);

        $this->get(route('games.index', ['discounted' => 1, 'sort' => 'discount_desc']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('can_filter_discount', false)
                ->where('filters.discounted', false)
                ->where('filters.sort', null)
                ->where('games.total', 2));

        $this->assertSame([$withOffer->id, $withoutOffer->id], $this->ids(['discounted' => 1, 'sort' => 'discount_desc']));
    }

    public function test_price_bounds_ignore_reserved_keys_and_suspended_sellers(): void
    {
        $game = $this->game([], [20, 35]);
        GamesKeys::factory()->reserved()->create(['game_id' => $game->id, 'price' => 1]);
        GamesKeys::factory()->forSeller(User::factory()->seller()->suspended()->create())
            ->create(['game_id' => $this->game()->id, 'price' => 2]);
        GamesKeys::factory()->forSeller(User::factory()->seller()->suspended()->create())
            ->create(['game_id' => $this->game()->id, 'price' => 500]);
        $this->game([], [60]);

        // Bornes des prix les plus bas par jeu : 20 (et non 35), puis 60.
        $this->get(route('games.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('price_bounds', ['min' => 20, 'max' => 60]));
    }

    public function test_equal_price_bounds_are_valid(): void
    {
        $game = $this->game([], [20]);

        $this->assertSame([$game->id], $this->ids(['price_min' => '20', 'price_max' => '20.00']));
    }

    public function test_the_number_of_queries_does_not_depend_on_the_number_of_games(): void
    {
        $action = $this->genre('Action');
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get(route('games.index', ['genres' => ['action'], 'price_max' => 100, 'sort' => 'price_asc']))->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };

        $this->game([], [10])->types()->attach($action);
        $withOneGame = $count();

        foreach (range(1, 15) as $i) {
            $game = $this->game(['initial_price' => 30], [10, [20, 10]]);
            $game->types()->attach($action);
        }

        $this->assertSame($withOneGame, $count());
    }

    public function test_the_number_of_queries_does_not_depend_on_the_number_of_genres(): void
    {
        $slugs = collect(range(1, 20))->map(function (int $i): string {
            $genre = $this->genre("Genre {$i}");
            $this->game()->types()->attach($genre);

            return $genre->slug;
        })->all();

        $count = function (array $genres): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get(route('games.index', ['genres' => $genres]))->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };

        $this->assertSame($count([$slugs[0]]), $count($slugs));
    }
}
