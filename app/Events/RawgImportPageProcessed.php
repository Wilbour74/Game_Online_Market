<?php

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * Une page RAWG vient d'être importée. La seed s'en sert pour afficher la
 * progression de l'import au fil de l'eau.
 */
class RawgImportPageProcessed
{
    use Dispatchable;

    public function __construct(
        public readonly int $page,
        public readonly int $pageImported,
        public readonly int $totalImported,
        public readonly int $limit,
    ) {}
}
