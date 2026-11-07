<?php

namespace App\Exceptions;

use RuntimeException;
use Throwable;

/**
 * Une API externe (RAWG, Steam, CheapShark) ne répond pas ou répond en erreur.
 * Le nom du service voyage avec l'exception : la seed s'arrête en le nommant,
 * et la file d'attente la traite comme toute autre erreur pour réessayer le job.
 */
class ExternalServiceUnavailable extends RuntimeException
{
    public function __construct(public readonly string $service, string $message, ?Throwable $previous = null)
    {
        parent::__construct($message, previous: $previous);
    }
}
