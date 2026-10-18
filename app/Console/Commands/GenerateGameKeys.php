<?php

namespace App\Console\Commands;

use App\Jobs\GenerateGameKeysJob;
use App\Models\Games;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('games:generate-keys')]
#[Description('Met en file la création de 5 à 10 codes de démonstration par jeu avec un prix CheapShark majoré')]
class GenerateGameKeys extends Command
{
    public function handle(): int
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->error('Les codes générés sont fictifs : cette commande est réservée aux environnements local/testing.');

            return self::FAILURE;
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

        if ($queued === 0) {
            $this->warn('Aucun jeu avec Steam AppID trouvé; aucun job n’a été créé.');

            return self::SUCCESS;
        }

        $this->info("{$queued} jobs de génération de clés ont été ajoutés à la file.");
        $this->warn('Les codes générés sont des valeurs de démonstration et ne sont pas des clés d’activation.');
        $this->line('Suivi : docker compose logs -f worker');

        return self::SUCCESS;
    }
}
