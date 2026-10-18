<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class CheapSharkPriceResolver
{
    /**
     * @return array{game_id: string, price: float}|null
     */
    public function resolve(int $steamAppId): ?array
    {
        $delay = (int) config('services.cheapshark.request_delay_ms', 1100);
        if ($delay > 0) {
            usleep($delay * 1000);
        }

        try {
            $response = Http::acceptJson()
                ->withUserAgent('GameOnlineMarket/1.0 (demo inventory price lookup)')
                ->timeout(15)
                ->retry(3, 1000, throw: false)
                ->get('https://www.cheapshark.com/api/1.0/games', [
                    'steamAppID' => $steamAppId,
                    'limit' => 1,
                ]);
        } catch (ConnectionException $exception) {
            throw new RuntimeException(
                "CheapShark lookup failed for Steam AppID {$steamAppId}.",
                previous: $exception,
            );
        }

        if ($response->failed()) {
            throw new RuntimeException(
                "CheapShark returned HTTP {$response->status()} for Steam AppID {$steamAppId}.",
            );
        }

        $games = $response->json();
        if (! is_array($games) || ! array_is_list($games)) {
            throw new RuntimeException(
                "CheapShark returned an invalid game list for Steam AppID {$steamAppId}.",
            );
        }

        foreach ($games as $game) {
            if (! is_array($game) || (string) ($game['steamAppID'] ?? '') !== (string) $steamAppId) {
                continue;
            }

            $price = filter_var($game['cheapest'] ?? null, FILTER_VALIDATE_FLOAT);
            $gameId = $game['gameID'] ?? null;
            if ($price === false || $price <= 0 || ! is_string($gameId) || $gameId === '') {
                return null;
            }

            return [
                'game_id' => $gameId,
                'price' => round($price, 2),
            ];
        }

        return null;
    }
}
