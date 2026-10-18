<?php

namespace App\Console\Commands;

use App\Jobs\ImportGamesJob;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('games:import {--limit=2000 : Nombre de jeux à importer}')]
#[Description('Lance en arrière-plan l’import des jeux RAWG les plus populaires')]
class ImportGames extends Command
{
    public function handle(): int
    {
        $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT);
        if ($limit === false || $limit < 1) {
            $this->error("L'option --limit doit être un entier supérieur à zéro.");

            return self::FAILURE;
        }

        $apiKey = config('services.rawg.api_key');
        if (! is_string($apiKey) || trim($apiKey) === '') {
            $this->error('La variable RAWG_API_KEY est absente ou vide.');

            return self::FAILURE;
        }

        ImportGamesJob::dispatch($limit);

        $this->info("Import des jeux lancé en arrière-plan (maximum {$limit} jeux).");
        $this->line('Consulte les journaux du worker avec : docker compose logs -f worker');

        return self::SUCCESS;
    }
}
