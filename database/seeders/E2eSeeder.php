<?php

namespace Database\Seeders;

use App\Models\Games;
use App\Models\GamesKeys;
use App\Models\User;
use Database\Seeders\Concerns\SeedsDemoData;
use Illuminate\Database\Seeder;

/**
 * Données fixes des tests Playwright (dossier e2e), sans appel réseau.
 */
class E2eSeeder extends Seeder
{
    use SeedsDemoData;

    public function run(): void
    {
        $this->ensureDemoEnvironment();

        User::factory()->create(['email' => 'acheteur@e2e.test']);

        foreach (['Portal E2E' => 10, 'Hadès E2E' => 20] as $name => $price) {
            $game = Games::factory()->create(['name' => $name, 'initial_price' => $price * 2]);
            GamesKeys::factory()->create(['game_id' => $game->id, 'price' => $price]);
        }
    }
}
