<?php

namespace App\Http\Controllers;

use App\Enums\GameKeyStatus;
use App\Models\Games;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class GamesController extends Controller
{
    public function index(): Response
    {
        // En vente : clé disponible du stock ggdeals, ou d'un vendeur qui n'est
        // ni suspendu ni anonymisé.
        $onSale = fn (Builder $query) => $query
            ->where('status', GameKeyStatus::AVAILABLE)
            ->whereNotNull('price')
            ->where(fn (Builder $owner) => $owner
                ->whereNull('user_id')
                ->orWhereHas('user', fn (Builder $user) => $user
                    ->whereNull('suspended_at')
                    ->whereNull('anonymized_at')));

        $games = Games::query()
            ->with('types')
            ->withCount(['keys as available_keys_count' => $onSale])
            // Prix payé, promotion déduite : même calcul que `unit_price` à la commande.
            ->withMin(
                ['keys as lowest_key_price' => $onSale],
                DB::raw('ROUND(price * (100 - COALESCE(promotion, 0)) / 100, 2)'),
            )
            ->orderBy('id')
            ->paginate(10);

        return Inertia::render('Games/Index', [
            'games' => $games,
        ]);
    }
}
