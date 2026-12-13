<?php

namespace Tests\Feature;

use App\Models\GameActivity;
use App\Models\Games;
use App\Models\GamesKeys;
use App\Models\GameType;
use App\Models\Order;
use App\Models\User;
use App\Services\UserAccountService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SmartRecommendationTest extends TestCase
{
    use RefreshDatabase;

    private const OLLAMA = 'http://host.docker.internal:11434/api/chat';

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    /**
     * @param  list<string>  $genres
     */
    private function game(string $name, array $genres = []): Games
    {
        $game = Games::factory()->create(['name' => $name]);

        foreach ($genres as $genre) {
            $game->types()->attach(GameType::query()->firstOrCreate(
                ['name' => $genre],
                ['slug' => str($genre)->slug()->toString()],
            ));
        }

        return $game;
    }

    private function buy(User $user, Games $game): void
    {
        $key = GamesKeys::factory()->sold()->create(['game_id' => $game->id]);
        Order::factory()->paid()->create(['user_id' => $user->id])->gameKeys()->attach($key->id, ['unit_price' => 10]);
    }

    public function test_game_pages_and_genre_filters_are_recorded_once_per_half_hour(): void
    {
        $user = User::factory()->create();
        $game = $this->game('Resident Evil 4', ['Action']);

        $this->actingAs($user)->get(route('games.show', $game))->assertOk();
        $this->actingAs($user)->get(route('games.show', $game))->assertOk();
        $this->actingAs($user)->get(route('games.index', ['genres' => ['action']]))->assertOk();
        $this->actingAs($user)->get(route('games.index', ['genres' => ['action'], 'page' => 2]))->assertOk();

        $this->assertSame(1, GameActivity::query()->where('type', GameActivity::GAME_VIEW)->where('game_id', $game->id)->count());
        $this->assertSame(1, GameActivity::query()->where('type', GameActivity::GENRE_VIEW)->count());

        $this->travel(31)->minutes();
        $this->actingAs($user)->get(route('games.show', $game))->assertOk();

        $this->assertSame(2, GameActivity::query()->where('type', GameActivity::GAME_VIEW)->count());
    }

    public function test_guests_have_no_activity_and_no_smart_recommendation(): void
    {
        $game = $this->game('Resident Evil 4', ['Action']);

        $this->get(route('games.show', $game))->assertOk();
        $this->get(route('games.index', ['genres' => ['action']]))->assertOk();
        $this->postJson(route('games.smart-recommendations'))->assertUnauthorized();

        $this->assertSame(0, GameActivity::query()->count());
        Http::assertNothingSent();
    }

    public function test_without_activity_the_user_is_asked_to_explore_first(): void
    {
        $this->game('Resident Evil 4', ['Action']);

        $this->actingAs(User::factory()->create())
            ->postJson(route('games.smart-recommendations'))
            ->assertUnprocessable()
            ->assertJsonPath('message', fn (string $message): bool => str_contains($message, 'Pas encore assez d’activité'));

        Http::assertNothingSent();
    }

    public function test_it_recommends_catalog_games_close_to_the_activity_without_purchased_ones(): void
    {
        $user = User::factory()->create();
        $viewed = $this->game('Resident Evil 4', ['Action', 'Horror']);
        $bought = $this->game('Dead Space', ['Action', 'Horror']);
        $this->game('Resident Evil 2', ['Horror']);
        $this->game('Zombie Army 4', ['Action']);
        $this->game('Stardew Valley', ['Simulation']);
        $this->buy($user, $bought);

        $this->actingAs($user)->get(route('games.show', $viewed))->assertOk();
        $this->actingAs($user)->get(route('games.index', ['genres' => ['horror']]))->assertOk();

        // Zombie Army 4, seulement cité dans l'introduction, n'est pas recommandé.
        Http::fake([
            self::OLLAMA => Http::response(['message' => ['content' => "Tu aimes l'horreur, comme Zombie Army 4.\n"
                ."- Resident Evil 2 : la même série\n"
                .'- Dead Space : déjà acheté']]),
        ]);

        $this->actingAs($user)
            ->postJson(route('games.smart-recommendations'))
            ->assertOk()
            ->assertExactJson([
                'answer' => "Tu aimes l'horreur, comme Zombie Army 4.\n- Resident Evil 2 : la même série",
                'recommendations' => ['Resident Evil 2'],
            ]);

        Http::assertSent(function (Request $request): bool {
            [$system, $profile] = [$request['messages'][0]['content'], $request['messages'][1]['content']];
            $catalog = substr($system, strpos($system, 'Catalogue du site'));

            return str_contains($catalog, 'Resident Evil 2')
                && str_contains($catalog, 'Zombie Army 4')
                // Jeux vu ou acheté, et jeu sans genre commun : absents du catalogue envoyé.
                && ! str_contains($catalog, 'Resident Evil 4')
                && ! str_contains($catalog, 'Dead Space')
                && ! str_contains($catalog, 'Stardew Valley')
                && str_contains($profile, 'Resident Evil 4 (Action, Horror)')
                && str_contains($profile, 'Genres qu’il visite le plus : Horror, Action')
                && str_contains($profile, 'Jeux qu’il a achetés : Dead Space');
        });
    }

    public function test_the_model_only_picks_catalog_names_and_the_answer_is_cached(): void
    {
        $user = User::factory()->create();
        $viewed = $this->game('Resident Evil 4', ['Action', 'Horror']);
        $this->game('Resident Evil 2', ['Horror']);
        $this->game('Zombie Army 4', ['Action']);

        $this->actingAs($user)->get(route('games.show', $viewed))->assertOk();
        $this->actingAs($user)->get(route('games.index', ['genres' => ['horror']]))->assertOk();

        // Réponse structurée : un jeu inconnu et un doublon sont ignorés.
        Http::fake([
            self::OLLAMA => Http::response(['message' => ['content' => json_encode([
                'games' => ['Resident Evil 2', 'Inconnu', 'Resident Evil 2', 'Zombie Army 4'],
            ])]]),
        ]);

        $expected = [
            'answer' => "Tu regardes surtout des jeux Horror, Action.\n"
                ."- Resident Evil 2 : Horror, comme les jeux que tu regardes\n"
                .'- Zombie Army 4 : Action, comme les jeux que tu regardes',
            'recommendations' => ['Resident Evil 2', 'Zombie Army 4'],
        ];

        $this->actingAs($user)->postJson(route('games.smart-recommendations'))->assertOk()->assertExactJson($expected);
        // Même activité : réponse en cache, pas de nouvel appel au modèle.
        $this->actingAs($user)->postJson(route('games.smart-recommendations'))->assertOk()->assertExactJson($expected);

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => $request['format']['properties']['games']['items']['enum'] === ['Resident Evil 2', 'Zombie Army 4']
            && $request['format']['properties']['games']['maxItems'] === 4
            && $request['options']['num_predict'] === 160);
    }

    public function test_closing_an_account_with_purchases_deletes_its_activity(): void
    {
        $user = User::factory()->create();
        $game = $this->game('Resident Evil 4', ['Action']);
        $this->buy($user, $game);
        $this->actingAs($user)->get(route('games.show', $game))->assertOk();

        app(UserAccountService::class)->close($user);

        $this->assertNotNull($user->fresh()->anonymized_at);
        $this->assertSame(0, GameActivity::query()->count());
    }
}
