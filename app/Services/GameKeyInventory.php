<?php

namespace App\Services;

use App\Models\GamesKeys;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * Modification et retrait d'une offre. La clé est relue sous verrou : la vente
 * peut aboutir entre le chargement de la page et l'action.
 */
class GameKeyInventory
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(GamesKeys $key, array $attributes): bool
    {
        return $this->whileChangeable($key, fn (GamesKeys $locked) => $locked->update($attributes));
    }

    public function withdraw(GamesKeys $key): bool
    {
        return $this->whileChangeable($key, function (GamesKeys $locked): void {
            GamesKeys::forgetAbandonedCheckouts([$locked->id]);
            $locked->delete();
        });
    }

    private function whileChangeable(GamesKeys $key, Closure $change): bool
    {
        return DB::transaction(function () use ($key, $change): bool {
            $locked = GamesKeys::query()->lockForUpdate()->find($key->id);

            if ($locked === null || ! $locked->canBeChanged()) {
                return false;
            }

            $change($locked);

            return true;
        });
    }
}
