<?php

namespace Tests\Feature;

use App\Enums\Launcher;
use App\Enums\StatusEnum;
use App\Models\Games;
use App\Models\GamesKeys;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsSales;
use Tests\TestCase;

/**
 * Guide d'activation par launcher : page publique, commande payée, fiche jeu.
 * Le texte des étapes vit dans resources/js/utils/activationGuides.json.
 */
class ActivationGuideTest extends TestCase
{
    use BuildsSales, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function launchers(): array
    {
        $cases = [];

        foreach (Launcher::cases() as $launcher) {
            $cases[$launcher->value] = [$launcher->value, $launcher->label()];
        }

        return $cases;
    }

    #[DataProvider('launchers')]
    public function test_the_public_guide_page_answers_for_each_launcher(string $value, string $label): void
    {
        // Page publique : pas besoin d'être connecté.
        $this->get("/activation/{$value}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Activation/Show')
                ->where('launcher', ['value' => $value, 'label' => $label])
                ->where('launchers', Launcher::options()));
    }

    public function test_the_guide_route_is_named_and_an_unknown_launcher_is_a_404(): void
    {
        $this->assertSame(url('/activation/gog'), route('activation.show', ['launcher' => 'gog']));

        foreach (['origin', 'Steam', 'steam.', 'unknown'] as $value) {
            $this->get("/activation/{$value}")->assertNotFound();
        }
    }

    public function test_the_guide_file_covers_every_launcher_with_three_to_five_steps(): void
    {
        $file = json_decode(file_get_contents(base_path('resources/js/utils/activationGuides.json')), true, flags: JSON_THROW_ON_ERROR);

        foreach (Launcher::cases() as $launcher) {
            $this->assertArrayHasKey($launcher->value, $file['guides'], "Pas de guide pour {$launcher->value}");

            $steps = $file['guides'][$launcher->value]['steps'];
            $this->assertGreaterThanOrEqual(3, count($steps), $launcher->value);
            $this->assertLessThanOrEqual(5, count($steps), $launcher->value);
            $this->assertCount(1, array_filter($steps, fn (array $step) => ($step['copyKey'] ?? false) === true), "{$launcher->value} : une étape colle la clé");
        }

        $this->assertStringContainsString('Ne partage jamais ta clé ni tes identifiants en dehors de ggdeals', $file['warning']);
        $this->assertStringContainsString('ggdeals et ses vendeurs ne te demanderont jamais ton mot de passe', $file['warning']);
    }

    public function test_a_paid_order_gives_each_key_the_launcher_of_its_guide_and_the_code_to_copy(): void
    {
        $buyer = User::factory()->create();
        $seller = User::factory()->seller()->create();
        $steam = GamesKeys::factory()->sold()->forSeller($seller)->onLauncher(Launcher::STEAM)->create(['code' => 'STEAM-AAAA-0001']);
        $gog = GamesKeys::factory()->sold()->forSeller($seller)->onLauncher(Launcher::GOG)->create(['code' => 'GOG-BBBB-0002']);
        $order = $this->paidOrder([[$steam, 10], [$gog, 12]], buyer: $buyer);

        $lines = $this->props($this->actingAs($buyer)->get(route('profile.orders.show', $order))->assertOk())['order']['lines'];

        $byLauncher = collect($lines)->keyBy('launcher');
        $this->assertEqualsCanonicalizing(['steam', 'gog'], $byLauncher->keys()->all());
        $this->assertSame('STEAM-AAAA-0001', $byLauncher['steam']['code']);
        $this->assertSame('GOG', $byLauncher['gog']['launcher_label']);
        $this->assertSame('GOG-BBBB-0002', $byLauncher['gog']['code']);
    }

    public function test_an_unpaid_order_gives_no_code_to_put_in_a_guide(): void
    {
        $buyer = User::factory()->create();
        $key = GamesKeys::factory()->reserved()->onLauncher(Launcher::EPIC)->create();
        $order = $this->pendingOrder([[$key, 10]], $buyer);

        $line = $this->props($this->actingAs($buyer)->get(route('profile.orders.show', $order))->assertOk())['order']['lines'][0];

        $this->assertNull($line['code']);
        $this->assertSame('epic', $line['launcher']);
    }

    public function test_the_game_page_gives_one_guide_link_per_launcher_on_sale(): void
    {
        $game = Games::factory()->create();
        GamesKeys::factory()->onLauncher(Launcher::GOG)->create(['game_id' => $game->id]);
        GamesKeys::factory()->onLauncher(Launcher::EA)->create(['game_id' => $game->id]);
        // Pas en vente : pas de lien.
        GamesKeys::factory()->reserved()->onLauncher(Launcher::UBISOFT)->create(['game_id' => $game->id]);

        $this->get(route('games.show', $game))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('game.launchers', [
                    ['value' => 'gog', 'label' => 'GOG'],
                    ['value' => 'ea', 'label' => 'EA app'],
                ]));

        foreach (['gog', 'ea'] as $value) {
            $this->get("/activation/{$value}")->assertOk();
        }
    }

    public function test_an_expired_order_gives_no_code(): void
    {
        $buyer = User::factory()->create();
        $key = GamesKeys::factory()->onLauncher(Launcher::STEAM)->create(['code' => 'EXPIRED-CODE-0001']);
        $order = $this->pendingOrder([[$key, 10]], $buyer);
        $order->update(['status' => StatusEnum::EXPIRED]);

        $response = $this->actingAs($buyer)->get(route('profile.orders.show', $order))->assertOk();

        $this->assertNull($this->props($response)['order']['lines'][0]['code']);
        $this->assertStringNotContainsString('EXPIRED-CODE-0001', $response->getContent());
    }

    public function test_the_public_guide_page_never_contains_a_key_even_for_a_buyer_with_a_paid_order(): void
    {
        $buyer = User::factory()->create();
        $key = GamesKeys::factory()->sold()->forSeller(User::factory()->seller()->create())->onLauncher(Launcher::STEAM)->create(['code' => 'STEAM-SECRET-0003']);
        $this->paidOrder([[$key, 10]], buyer: $buyer);

        $response = $this->actingAs($buyer)->get('/activation/steam')->assertOk();

        $this->assertNoKeyCodeIn($response, $key);
    }

    public function test_a_game_without_an_offer_on_sale_has_no_guide_link(): void
    {
        $game = Games::factory()->create();
        GamesKeys::factory()->sold()->forSeller(User::factory()->seller()->create())->onLauncher(Launcher::GOG)->create(['game_id' => $game->id]);

        $this->get(route('games.show', $game))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('game.launchers', []));
    }

    public function test_a_guest_opening_an_order_is_redirected_to_login(): void
    {
        $order = $this->pendingOrder([[GamesKeys::factory()->reserved()->create(), 10]]);

        $this->get("/profile/orders/{$order->id}")->assertRedirect(route('login'));
    }
}
