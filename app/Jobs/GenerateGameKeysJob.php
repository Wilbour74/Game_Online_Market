<?php

namespace App\Jobs;

use App\Enums\GameKeyStatus;
use App\Enums\Launcher;
use App\Models\Games;
use App\Models\GamesKeys;
use App\Services\CheapSharkPriceResolver;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;

class GenerateGameKeysJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 180;

    public int $uniqueFor = 86400;

    public function __construct(public int $gameId) {}

    public function handle(CheapSharkPriceResolver $priceResolver): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('Generated demo codes may only be created in local or testing environments.');
        }

        $game = Games::query()->find($this->gameId);
        if ($game === null || $game->steam_id === null) {
            Log::warning('Game key generation skipped because the game has no Steam AppID.', [
                'game_id' => $this->gameId,
            ]);

            return;
        }

        $priceData = $priceResolver->resolve($game->steam_id);
        if ($priceData === null) {
            Log::info('Game key generation skipped because CheapShark has no priced matching game.', [
                'game_id' => $game->id,
                'steam_app_id' => $game->steam_id,
            ]);

            return;
        }

        $keyCount = self::stock($game, $priceData['price']);

        Log::info('Generated demo game keys with CheapShark-based prices.', [
            'game_id' => $game->id,
            'steam_app_id' => $game->steam_id,
            'key_count' => $keyCount,
            'base_price' => $priceData['price'],
            'price_with_margin' => round($priceData['price'] * 1.10, 2),
        ]);
    }

    /**
     * Crée ou met à jour 5 à 10 clés ggdeals du jeu, vendues au prix de
     * référence majoré de 10 %. Renvoie le nombre de clés en stock.
     */
    public static function stock(Games $game, float $basePrice): int
    {
        return DB::transaction(function () use ($game, $basePrice): int {
            // Prix de référence sans majoration : le catalogue le compare aux offres.
            $game->forceFill(['initial_price' => $basePrice])->save();

            $keys = GamesKeys::query()
                ->where('game_id', $game->id)
                ->whereNull('user_id')
                ->where('launcher', Launcher::STEAM)
                ->where('status', GameKeyStatus::AVAILABLE)
                ->whereDoesntHave('orders')
                ->orderBy('id')
                ->get();

            $targetCount = min(10, max(5, $keys->count() ?: random_int(5, 10)));
            $priceWithMargin = round($basePrice * 1.10, 2);

            foreach ($keys->take($targetCount) as $key) {
                $key->price = $priceWithMargin;
                $key->save();
            }

            for ($index = $keys->count(); $index < $targetCount; $index++) {
                GamesKeys::query()->create([
                    'game_id' => $game->id,
                    // Stock ggdeals : clé Steam, prix de référence majoré de 10 %.
                    'launcher' => Launcher::STEAM,
                    'price' => $priceWithMargin,
                    'code' => Str::upper(Str::random(32)),
                    'status' => GameKeyStatus::AVAILABLE,
                ]);
            }

            return $targetCount;
        });
    }

    public function uniqueId(): string
    {
        return "game-keys-{$this->gameId}";
    }
}
