<?php

namespace Database\Seeders\Concerns;

use App\Exceptions\ExternalServiceUnavailable;
use RuntimeException;

/**
 * Garde-fou, messages et chronométrage communs aux seeders de démonstration.
 */
trait SeedsDemoData
{
    /**
     * Chaque seeder vérifie lui-même l'environnement : `db:seed --class=...`
     * ne passe pas par DatabaseSeeder, et la seed crée des admins au mot de passe
     * connu et des codes de clés fictifs.
     */
    protected function ensureDemoEnvironment(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('Les données de démonstration sont réservées aux environnements local et testing.');
        }
    }

    protected function serviceDown(ExternalServiceUnavailable $exception): RuntimeException
    {
        $hint = match ($exception->service) {
            'RAWG' => "Vérifie RAWG_API_KEY et l'accès réseau à api.rawg.io.",
            'Steam' => "Vérifie l'accès réseau à store.steampowered.com, ou augmente STEAM_SEARCH_DELAY_MS si Steam limite les requêtes.",
            'CheapShark' => "Vérifie l'accès réseau à www.cheapshark.com, ou augmente CHEAPSHARK_REQUEST_DELAY_MS si CheapShark limite les requêtes.",
            default => "Vérifie l'accès réseau.",
        };

        return new RuntimeException(
            "Seed interrompue, {$exception->service} est indisponible : {$exception->getMessage()} {$hint} "
            ."Aucun compte ni commande n'a été créé par ce passage ; les jeux déjà importés seront réutilisés à la relance de php artisan db:seed.",
            previous: $exception,
        );
    }

    protected function info(string $message): void
    {
        $this->command?->info($message);
    }

    protected function warn(string $message): void
    {
        $this->command?->warn($message);
    }

    protected function elapsedSince(float $startedAt): string
    {
        return $this->duration(microtime(true) - $startedAt);
    }

    protected function duration(float $seconds): string
    {
        $seconds = (int) round($seconds);

        return $seconds < 60
            ? "{$seconds} s"
            : sprintf('%d min %02d s', intdiv($seconds, 60), $seconds % 60);
    }
}
