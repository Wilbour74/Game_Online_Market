<?php

namespace Database\Seeders;

use Database\Seeders\Concerns\SeedsDemoData;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use SeedsDemoData, WithoutModelEvents;

    /**
     * Chaque étape s'appuie sur la précédente : catalogue RAWG, stock ggdeals,
     * puis comptes, offres des vendeurs et commandes.
     */
    public function run(): void
    {
        $this->ensureDemoEnvironment();

        $this->call([
            GamesSeeder::class,
            GamesKeysSeeder::class,
            DemoDataSeeder::class,
        ]);
    }
}
