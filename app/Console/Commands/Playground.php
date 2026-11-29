<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('playground {file : Fichier PHP de .playground à exécuter}')]
#[Description('Exécute un fichier PHP de .playground dans Laravel')]
class Playground extends Command
{
    public function handle(): int
    {
        if (! app()->environment('local')) {
            $this->error('Le playground est disponible uniquement dans l’environnement local.');

            return self::FAILURE;
        }

        $playgroundDirectory = realpath(base_path('.playground'));
        $file = realpath(base_path('.playground/'.$this->argument('file')));

        if (
            $playgroundDirectory === false
            || $file === false
            || ! str_starts_with($file, $playgroundDirectory.DIRECTORY_SEPARATOR)
            || ! is_file($file)
            || pathinfo($file, PATHINFO_EXTENSION) !== 'php'
        ) {
            $this->error('Le fichier doit être un fichier PHP existant dans .playground/.');

            return self::FAILURE;
        }

        (static function (string $file): void {
            require $file;
        })($file);

        return self::SUCCESS;
    }
}
