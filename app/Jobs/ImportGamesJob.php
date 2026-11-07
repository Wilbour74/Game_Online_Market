<?php

namespace App\Jobs;

use App\Events\RawgImportPageProcessed;
use App\Exceptions\ExternalServiceUnavailable;
use App\Models\Games;
use App\Services\CheapSharkPriceResolver;
use App\Services\RawgGameImporter;
use App\Services\SteamAppIdResolver;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\Client\ConnectionException;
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

        try {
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
        } catch (ConnectionException $exception) {
            // L'exception de Guzzle cite l'URL complète, clé RAWG comprise : elle
            // n'est pas chaînée, pour que la clé n'atteigne ni les journaux ni
            // failed_jobs. Seule sa cause, nettoyée, est gardée.
            throw new ExternalServiceUnavailable(
                'RAWG',
                "RAWG ne répond pas (page {$this->page}) : ".self::withoutApiKey($exception->getMessage(), $apiKey),
            );
        }

        if ($response->failed()) {
            throw new ExternalServiceUnavailable('RAWG', "RAWG a répondu HTTP {$response->status()} (page {$this->page}).");
        }

        $games = $response->json('results');
        if (! is_array($games)) {
            throw new ExternalServiceUnavailable('RAWG', "RAWG a renvoyé une liste de jeux invalide (page {$this->page}).");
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
        RawgImportPageProcessed::dispatch($this->page, $importedCount, $totalImported, $this->limit);

        if ($totalImported >= $this->limit) {
            Log::info('RAWG game import completed.', [
                'imported' => $totalImported,
                'requested' => $this->limit,
            ]);
            $this->dispatchDemoKeyJobs();

            return;
        }

        if (is_string($nextPage) && $nextPage !== '') {
            $this->chain(new self($this->limit, $this->page + 1, $totalImported, $this->generateDemoKeys));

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

    /**
     * Exécute l'import en entier dans ce processus, pages suivantes et jobs de
     * clés compris. Utilisé par la seed : l'appelant ne reprend la main qu'une
     * fois tout en base, sans worker.
     */
    public static function runInline(int $limit, bool $generateDemoKeys = false): void
    {
        app()->call([(new self($limit, generateDemoKeys: $generateDemoKeys))->onConnection('sync'), 'handle']);
    }

    /**
     * Sur la connexion sync, la suite tourne ici en appelant handle() : passer
     * par dispatchSync relâcherait à la fin le verrou ShouldBeUnique d'un job
     * identique resté en file, et passer par la file attendrait un worker.
     */
    private function chain(ShouldQueue $job): void
    {
        if ($this->connection === 'sync') {
            app()->call([$job->onConnection('sync'), 'handle']);

            return;
        }

        dispatch($job);
    }

    /**
     * Retire la clé de tout message qui la citerait, encodée ou non dans une URL.
     */
    private static function withoutApiKey(string $message, string $apiKey): string
    {
        $message = str_replace([$apiKey, rawurlencode($apiKey), urlencode($apiKey)], '***', $message);

        return (string) preg_replace('/([?&]key=)[^&\s]*/i', '$1***', $message);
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
                    $this->chain(new GenerateGameKeysJob($game->id));
                    $queued++;
                }
            });

        Log::info('Demo game-key generation queued after RAWG import.', [
            'queued_jobs' => $queued,
        ]);
    }
}
