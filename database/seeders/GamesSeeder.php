<?php

namespace Database\Seeders;

use App\Models\Games;
use App\Services\CheapSharkPriceResolver;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Log;

class GamesSeeder extends Seeder
{
    public function run(CheapSharkPriceResolver $priceResolver): void
    {
        $updated = 0;
        $withoutPrice = 0;

        Games::query()
            ->whereNotNull('steam_id')
            ->orderBy('id')
            ->chunkById(100, function ($games) use ($priceResolver, &$updated, &$withoutPrice): void {
                foreach ($games as $game) {
                    $priceData = $priceResolver->resolve($game->steam_id);
                    if ($priceData === null) {
                        $withoutPrice++;

                        continue;
                    }

                    $game->initial_price = $priceData['price'];
                    $game->save();
                    $updated++;
                }
            });

        Log::info('Initial prices refreshed for imported games.', [
            'updated' => $updated,
            'without_price' => $withoutPrice,
        ]);
    }
}
