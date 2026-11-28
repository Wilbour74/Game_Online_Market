<?php

namespace Tests\Feature;

use App\Enums\Launcher;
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
 * Le texte des étapes vit dans resources/js/utils/activationGuides.js.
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
        $source = file_get_contents(base_path('resources/js/utils/activationGuides.js'));
        // Les guides sont dans `activationGuides` : on isole l'objet, avant `guideFor`.
        $guides = substr($source, (int) strpos($source, 'export const activationGuides'), (int) strpos($source, 'export const guideFor') - (int) strpos($source, 'export const activationGuides'));

        foreach (Launcher::cases() as $index => $launcher) {
            $start = strpos($guides, "\n    {$launcher->value}: {");
            $this->assertNotFalse($start, "Pas de guide pour {$launcher->value}");

            $next = Launcher::cases()[$index + 1] ?? null;
            $end = $next ? strpos($guides, "\n    {$next->value}: {") : strlen($guides);
            $block = substr($guides, $start, $end - $start);

            $steps = substr_count($block, 'title:');
            $this->assertGreaterThanOrEqual(3, $steps, $launcher->value);
            $this->assertLessThanOrEqual(5, $steps, $launcher->value);
            $this->assertSame(1, substr_count($block, 'copyKey: true'), "{$launcher->value} : une étape colle la clé");
        }

        $this->assertStringContainsString('Ne partage jamais ta clé ni tes identifiants en dehors de ggdeals', $source);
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
}
