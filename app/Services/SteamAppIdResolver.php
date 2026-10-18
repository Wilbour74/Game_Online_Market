<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;

class SteamAppIdResolver
{
    public function resolve(string $gameName): ?int
    {
        $normalizedName = $this->normalizeName($gameName);
        if ($normalizedName === '') {
            return null;
        }

        $cacheKey = 'steam-app-id:'.hash('sha256', $normalizedName);
        $cachedId = Cache::get($cacheKey);
        if (is_int($cachedId)) {
            return $cachedId > 0 ? $cachedId : null;
        }

        $delay = (int) config('services.steam.search_delay_ms', 250);
        if ($delay > 0) {
            usleep($delay * 1000);
        }

        try {
            $response = Http::acceptJson()
                ->timeout(5)
                ->retry(2, 500, throw: false)
                ->get('https://store.steampowered.com/api/storesearch/', [
                    'term' => $gameName,
                    'l' => 'english',
                    'cc' => 'US',
                ]);
        } catch (ConnectionException $exception) {
            Log::warning('Steam Store search request failed.', [
                'game' => $gameName,
                'error' => $exception->getMessage(),
            ]);

            throw new RuntimeException("Steam Store search failed for {$gameName}.", previous: $exception);
        }

        if ($response->failed()) {
            Log::warning('Steam Store search returned an unsuccessful response.', [
                'game' => $gameName,
                'status' => $response->status(),
            ]);

            throw new RuntimeException("Steam Store search returned HTTP {$response->status()} for {$gameName}.");
        }

        $items = $response->json('items');
        if (! is_array($items)) {
            Log::warning('Steam Store search returned an invalid response.', [
                'game' => $gameName,
            ]);

            throw new RuntimeException("Steam Store search returned an invalid response for {$gameName}.");
        }

        $matchingIds = [];
        foreach ($items as $item) {
            if (! is_array($item)
                || ($item['type'] ?? null) !== 'app'
                || ! is_string($item['name'] ?? null)
                || $this->normalizeName($item['name']) !== $normalizedName) {
                continue;
            }

            $appId = filter_var($item['id'] ?? null, FILTER_VALIDATE_INT);
            if ($appId !== false && $appId > 0) {
                $matchingIds[$appId] = $appId;
            }
        }

        if (count($matchingIds) === 1) {
            $appId = reset($matchingIds);
            Cache::put($cacheKey, $appId, now()->addDays(30));

            return $appId;
        }

        if (count($matchingIds) > 1) {
            Log::warning('Steam Store search returned multiple exact title matches.', [
                'game' => $gameName,
                'app_ids' => array_values($matchingIds),
            ]);
        }

        Cache::put($cacheKey, 0, now()->addDays(7));

        return null;
    }

    private function normalizeName(string $name): string
    {
        $name = Str::ascii(Str::lower($name));
        $name = preg_replace('/[^a-z0-9]+/', ' ', $name) ?? '';

        return trim($name);
    }
}
