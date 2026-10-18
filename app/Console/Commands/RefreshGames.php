<?php

namespace App\Console\Commands;

use App\Jobs\ImportGamesJob;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;

#[Signature('games:refresh {--limit=2000 : Nombre de jeux à importer} {--fresh : Réinitialiser toutes les tables avant l’import}')]
#[Description('Orchestre la réinitialisation facultative, l’import RAWG et la génération de codes de démonstration')]
class RefreshGames extends Command
{
    public function handle(): int
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->error('Cette commande est réservée aux environnements local/testing.');

            return self::FAILURE;
        }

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

        if ($this->option('fresh')) {
            $this->warn('Toutes les tables et données de la base vont être supprimées.');

            $exitCode = Artisan::call('migrate:fresh', ['--force' => true]);
            $this->output->write(Artisan::output());

            if ($exitCode !== self::SUCCESS) {
                $this->error('La réinitialisation de la base a échoué; aucun import n’a été lancé.');

                return self::FAILURE;
            }
        }

        ImportGamesJob::dispatch(limit: $limit, generateDemoKeys: true);

        $this->info("Orchestration lancée : import jusqu’à {$limit} jeux, puis création des entrées de démonstration.");
        $this->warn('Les codes générés sont des valeurs de démonstration et ne sont pas des clés d’activation.');
        $this->line('Suivi : docker compose logs -f worker');

        return self::SUCCESS;
    }
}
