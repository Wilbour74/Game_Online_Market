<?php

namespace App\Services;

use App\Exceptions\ExternalServiceRateLimited;
use App\Exceptions\ExternalServiceUnavailable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

class CheapSharkPriceResolver
{
    /** Nombre d'essais d'un même appel avant d'abandonner. */
    public const ATTEMPTS = 4;

    /** Attente maximale entre deux essais, même si Retry-After demande plus. */
    private const MAX_WAIT_MS = 30_000;

    /**
     * @return array{game_id: string, price: float}|null
     */
    public function resolve(int $steamAppId): ?array
    {
        $delay = (int) config('services.cheapshark.request_delay_ms', 1100);
        if ($delay > 0) {
            Sleep::for($delay)->milliseconds();
        }

        try {
            $response = Http::acceptJson()
                ->withUserAgent('GameOnlineMarket/1.0 (demo inventory price lookup)')
                ->timeout(15)
                // 429 (trop de requêtes) et 5xx sont passagers : on attend ce que
                // demande Retry-After, sinon 2 s, 4 s puis 8 s, avant de réessayer.
                ->retry(
                    self::ATTEMPTS,
                    fn (int $attempt, mixed $exception): int => $this->waitBeforeRetry($attempt, $exception),
                    throw: false,
                )
                ->get('https://www.cheapshark.com/api/1.0/games', [
                    'steamAppID' => $steamAppId,
                    'limit' => 1,
                ]);
        } catch (ConnectionException $exception) {
            throw new ExternalServiceUnavailable(
                'CheapShark',
                "CheapShark ne répond pas (Steam AppID {$steamAppId}).",
                $exception,
            );
        }

        if ($response->status() === 429) {
            throw new ExternalServiceRateLimited(
                'CheapShark',
                "CheapShark limite les requêtes (HTTP 429, Steam AppID {$steamAppId}).",
            );
        }

        if ($response->failed()) {
            throw new ExternalServiceUnavailable(
                'CheapShark',
                "CheapShark a répondu HTTP {$response->status()} (Steam AppID {$steamAppId}).",
            );
        }

        $games = $response->json();
        if (! is_array($games) || ! array_is_list($games)) {
            throw new ExternalServiceUnavailable(
                'CheapShark',
                "CheapShark a renvoyé une liste de jeux invalide (Steam AppID {$steamAppId}).",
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

    private function waitBeforeRetry(int $attempt, mixed $exception): int
    {
        $retryAfter = $exception instanceof RequestException
            ? $exception->response->header('Retry-After')
            : '';

        $wait = is_numeric($retryAfter)
            ? (int) $retryAfter * 1000
            : 1000 * 2 ** $attempt;

        return min($wait, self::MAX_WAIT_MS);
    }
}
