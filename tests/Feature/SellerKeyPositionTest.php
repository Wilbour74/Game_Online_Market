<?php

namespace Tests\Feature;

use App\Enums\Launcher;
use App\Models\Games;
use App\Models\GamesKeys;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SellerKeyPositionTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<int, array{position: ?int, offers_count: ?int}> par id de clé
     */
    private function positions(User $seller, string $url = '/seller/keys'): array
    {
        $keys = [];

        $this->actingAs($seller)->get($url)->assertInertia(function (Assert $page) use (&$keys): void {
            foreach ($page->toArray()['props']['keys']['data'] as $key) {
                $keys[$key['id']] = ['position' => $key['position'], 'offers_count' => $key['offers_count']];
            }
        });

        return $keys;
    }

    public function test_the_position_is_ranked_by_paid_price_among_offers_on_the_same_game_and_launcher(): void
    {
        $seller = User::factory()->seller()->create();
        $game = Games::factory()->create();

        $mine = GamesKeys::factory()->forSeller($seller)->create(['game_id' => $game->id, 'price' => 20.00]);
        GamesKeys::factory()->create(['game_id' => $game->id, 'price' => 10.00]);
        GamesKeys::factory()->create(['game_id' => $game->id, 'price' => 30.00]);
        // Autre launcher et autre jeu : hors classement.
        GamesKeys::factory()->onLauncher(Launcher::GOG)->create(['game_id' => $game->id, 'price' => 1.00]);
        GamesKeys::factory()->create(['price' => 1.00]);

        $this->assertSame(['position' => 2, 'offers_count' => 3], $this->positions($seller)[$mine->id]);

        // La promotion compte dans le prix payé ; réservée, vendue, sans prix ou vendeur suspendu sont ignorées.
        $promoted = GamesKeys::factory()->forSeller($seller)->create(['game_id' => $game->id, 'price' => 20.00, 'promotion' => 50]);
        GamesKeys::factory()->reserved()->create(['game_id' => $game->id, 'price' => 1.00]);
        GamesKeys::factory()->sold()->create(['game_id' => $game->id, 'price' => 2.00]);
        GamesKeys::factory()->create(['game_id' => $game->id, 'price' => null]);
        GamesKeys::factory()->forSeller(User::factory()->seller()->suspended()->create())
            ->create(['game_id' => $game->id, 'price' => 3.00]);

        $this->assertSame(['position' => 2, 'offers_count' => 4], $this->positions($seller)[$promoted->id]);
    }

    public function test_ties_go_to_the_oldest_offer(): void
    {
        $seller = User::factory()->seller()->create();
        $game = Games::factory()->create();

        GamesKeys::factory()->create(['game_id' => $game->id, 'price' => 10.00, 'created_at' => now()->subDays(3)]);
        $mine = GamesKeys::factory()->forSeller($seller)->create(['game_id' => $game->id, 'price' => 10.00, 'created_at' => now()->subDay()]);
        $newer = GamesKeys::factory()->forSeller($seller)->create(['game_id' => $game->id, 'price' => 10.00, 'created_at' => now()]);

        $positions = $this->positions($seller);

        $this->assertSame(2, $positions[$mine->id]['position']);
        $this->assertSame(3, $positions[$newer->id]['position']);
    }

    public function test_only_available_keys_get_a_position(): void
    {
        $seller = User::factory()->seller()->create();
        $game = Games::factory()->create();

        $reserved = GamesKeys::factory()->forSeller($seller)->reserved()->create(['game_id' => $game->id]);
        $sold = GamesKeys::factory()->forSeller($seller)->sold()->create(['game_id' => $game->id]);
        $unpriced = GamesKeys::factory()->forSeller($seller)->create(['game_id' => $game->id, 'price' => null]);

        $positions = $this->positions($seller);

        foreach ([$reserved, $sold, $unpriced] as $key) {
            $this->assertSame(['position' => null, 'offers_count' => null], $positions[$key->id]);
        }
    }
}
