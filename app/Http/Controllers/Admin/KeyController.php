<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\SearchRequest;
use App\Models\GamesKeys;
use App\Services\GameKeyInventory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class KeyController extends Controller
{
    private const PER_PAGE = 15;

    public function index(SearchRequest $request): Response
    {
        Gate::authorize('viewAny', GamesKeys::class);

        $search = $request->validated('search');

        $query = GamesKeys::query()
            ->with(['game:id,name', 'user:id,name'])
            ->withExists('orders')
            ->when($search, fn ($query) => $query->where(fn ($query) => $query
                ->whereHas('game', fn ($games) => $games->whereContains('name', $search))
                ->orWhereHas('user', fn ($users) => $users->whereContains('name', $search))))
            ->latest()
            ->orderByDesc('id');

        return Inertia::render('Admin/Keys/Index', [
            'keys' => $this->paginated($query, self::PER_PAGE)->through(fn (GamesKeys $key): array => [
                'id' => $key->id,
                'game_name' => $key->game->name,
                'seller_name' => $key->user->name ?? 'ggdeals',
                'launcher' => $key->launcher->value,
                'launcher_label' => $key->launcher->label(),
                'price' => $key->price === null ? null : (float) $key->price,
                'promotion' => $key->promotion,
                'status' => $key->status->value,
                'created_at' => $key->created_at?->toIso8601String(),
                'can_change' => $key->canBeChanged(),
            ]),
            'filters' => ['search' => $search],
        ]);
    }

    public function destroy(GamesKeys $gameKey, GameKeyInventory $inventory): RedirectResponse
    {
        Gate::authorize('withdraw', $gameKey);

        return $inventory->withdraw($gameKey)
            ? back()->with('success', 'Offre retirée de la vente.')
            : back()->with('error', 'Seule une clé disponible peut être retirée de la vente.');
    }
}
