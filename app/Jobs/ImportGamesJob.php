<?php

namespace App\Jobs;

use App\Models\Games;
use App\Services\CheapSharkPriceResolver;
use App\Services\RawgGameImporter;
use App\Services\SteamAppIdResolver;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class ImportGamesJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 300;

    public int $uniqueFor = 300;

    public function __construct(
        public int $limit = 2000,
        public int $page = 1,
        public int $importedCount = 0,
        public bool $generateDemoKeys = false,
    ) {}

    public function handle(
        RawgGameImporter $importer,
        SteamAppIdResolver $steamAppIdResolver,
        CheapSharkPriceResolver $priceResolver,
    ): void {
        if ($this->importedCount >= $this->limit) {
            Log::info('RAWG game import completed.', [
                'imported' => $this->importedCount,
                'requested' => $this->limit,
            ]);
            $this->dispatchDemoKeyJobs();

            return;
        }

        $apiKey = config('services.rawg.api_key');
        if (! is_string($apiKey) || trim($apiKey) === '') {
            throw new RuntimeException('The RAWG_API_KEY configuration is missing.');
        }

        $response = Http::acceptJson()
            ->timeout(20)
            ->retry(2, 1000, throw: false)
            ->get('https://api.rawg.io/api/games', [
                'key' => $apiKey,
                'ordering' => '-added',
                'page' => $this->page,
                'page_size' => 40,
                'platforms' => 4,
                'dates' => '2018-01-01,'.now()->toDateString(),
            ]);

        if ($response->failed()) {
            throw new RuntimeException("RAWG returned HTTP {$response->status()} on page {$this->page}.");
        }

        $games = $response->json('results');
        if (! is_array($games)) {
            throw new RuntimeException("RAWG returned an invalid game list on page {$this->page}.");
        }

        $remaining = $this->limit - $this->importedCount;
        $importedCount = $importer->importPage($games, $remaining, $steamAppIdResolver, $priceResolver);
        $totalImported = $this->importedCount + $importedCount;
        $nextPage = $response->json('next');

        Log::info('RAWG import page processed.', [
            'page' => $this->page,
            'page_imported' => $importedCount,
            'total_imported' => $totalImported,
            'requested' => $this->limit,
        ]);

        if ($totalImported >= $this->limit) {
            Log::info('RAWG game import completed.', [
                'imported' => $totalImported,
                'requested' => $this->limit,
            ]);
            $this->dispatchDemoKeyJobs();

            return;
        }

        if (is_string($nextPage) && $nextPage !== '') {
            self::dispatch($this->limit, $this->page + 1, $totalImported, $this->generateDemoKeys);

            return;
        }

        Log::warning('RAWG ran out of games before the requested import limit was reached.', [
            'imported' => $totalImported,
            'requested' => $this->limit,
        ]);
        $this->dispatchDemoKeyJobs();
    }

    public function uniqueId(): string
    {
        return "rawg-games-{$this->limit}-{$this->page}-{$this->importedCount}-".(int) $this->generateDemoKeys;
    }

    private function dispatchDemoKeyJobs(): void
    {
        if (! $this->generateDemoKeys) {
            return;
        }

        $queued = 0;
        Games::query()
            ->whereNotNull('steam_id')
            ->orderBy('id')
            ->chunkById(100, function ($games) use (&$queued): void {
                foreach ($games as $game) {
                    GenerateGameKeysJob::dispatch($game->id);
                    $queued++;
                }
            });

        Log::info('Demo game-key generation queued after RAWG import.', [
            'queued_jobs' => $queued,
        ]);
    }
}
