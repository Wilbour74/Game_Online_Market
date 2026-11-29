<?php

namespace Tests\Feature;

use App\Enums\Launcher;
use App\Enums\StatusEnum;
use App\Models\Games;
use App\Models\GamesKeys;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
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

    public function test_the_public_guide_page_answers_for_each_launcher_and_unknown_ones_are_a_404(): void
    {
        foreach (Launcher::cases() as $launcher) {
            // Page publique : pas besoin d'être connecté.
            $this->get("/activation/{$launcher->value}")
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->component('Activation/Show')
                    ->where('launcher', ['value' => $launcher->value, 'label' => $launcher->label()]));
        }

        $this->get('/activation/origin')->assertNotFound();
    }

    public function test_codes_are_given_for_a_paid_order_only_and_never_on_the_public_guide(): void
    {
        $buyer = User::factory()->create();
        $seller = User::factory()->seller()->create();
        $sold = GamesKeys::factory()->sold()->forSeller($seller)->onLauncher(Launcher::GOG)->create(['code' => 'GOG-BBBB-0002']);
        $paid = $this->paidOrder([[$sold, 12]], buyer: $buyer);
        $pendingKey = GamesKeys::factory()->reserved()->onLauncher(Launcher::EPIC)->create(['code' => 'PENDING-CODE-0001']);
        $pending = $this->pendingOrder([[$pendingKey, 10]], $buyer);
        $expiredKey = GamesKeys::factory()->onLauncher(Launcher::STEAM)->create(['code' => 'EXPIRED-CODE-0001']);
        $expired = $this->pendingOrder([[$expiredKey, 10]], $buyer);
        $expired->update(['status' => StatusEnum::EXPIRED]);

        $line = $this->props($this->actingAs($buyer)->get(route('profile.orders.show', $paid))->assertOk())['order']['lines'][0];
        $this->assertSame('GOG-BBBB-0002', $line['code']);
        $this->assertSame('GOG', $line['launcher_label']);

        foreach ([$pending, $expired] as $order) {
            $response = $this->actingAs($buyer)->get(route('profile.orders.show', $order))->assertOk();
            $this->assertNull($this->props($response)['order']['lines'][0]['code']);
        }

        $this->assertNoKeyCodeIn($this->actingAs($buyer)->get('/activation/gog')->assertOk(), $sold);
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
    }
}
