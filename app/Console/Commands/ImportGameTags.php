<?php

namespace App\Console\Commands;

use App\Models\Games;
use App\Services\RawgGameImporter;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

#[Signature('games:tags {--all : Recharger aussi les jeux qui ont déjà leurs tags}')]
#[Description('Récupère sur RAWG les tags (zombies, co-op…) des jeux déjà importés, pour le conseiller IA')]
class ImportGameTags extends Command
{
    public function handle(RawgGameImporter $importer): int
    {
        $apiKey = config('services.rawg.api_key');
        if (! is_string($apiKey) || trim($apiKey) === '') {
            $this->error('La variable RAWG_API_KEY est absente ou vide.');

            return self::FAILURE;
        }

        $games = Games::query()
            ->where('licence', 'like', 'RAWG-%')
            ->when(! $this->option('all'), fn ($query) => $query->whereNull('tags'))
            ->orderBy('id')
            ->get(['id', 'licence', 'name']);

        $updated = 0;
        $failed = 0;

        foreach ($games as $game) {
            $rawgId = substr($game->licence, strlen('RAWG-'));

            if (! ctype_digit($rawgId)) {
                continue;
            }

            // Le message d'erreur HTTP cite l'URL, clé comprise : il n'est jamais affiché.
            try {
                $response = Http::acceptJson()
                    ->timeout(20)
                    ->retry(2, 1000, throw: false)
                    ->get('https://api.rawg.io/api/games/'.$rawgId, ['key' => $apiKey]);
            } catch (ConnectionException) {
                $response = null;
            }

            $tags = $response?->successful() && is_array($response->json()) ? $importer->tagSlugs($response->json()) : null;

            if ($tags === null) {
                $failed++;
                $this->warn("Tags introuvables pour {$game->name}.");

                continue;
            }

            $game->forceFill(['tags' => $tags])->save();
            $updated++;
        }

        $this->info("Tags enregistrés pour {$updated} jeu(x), {$failed} échec(s).");

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
