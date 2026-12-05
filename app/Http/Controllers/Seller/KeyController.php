<?php

namespace App\Http\Controllers\Seller;

use App\Enums\GameKeyStatus;
use App\Enums\Launcher;
use App\Http\Controllers\Controller;
use App\Http\Requests\Seller\KeyListRequest;
use App\Http\Requests\Seller\StoreGameKeyRequest;
use App\Http\Requests\Seller\UpdateGameKeyRequest;
use App\Models\GamesKeys;
use App\Services\GameKeyInventory;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class KeyController extends Controller
{
    private const PER_PAGE = 15;

    private const LOCKED_MESSAGE = 'Seule une clé disponible peut être modifiée ou retirée.';

    public function index(KeyListRequest $request): Response
    {
        $status = $request->validated('status');

        $query = $request->user()->gameKeys()
            ->with('game:id,name,image')
            ->withExists('orders')
            ->when($status, fn ($query) => $query->where('status', $status))
            ->latest()
            ->orderByDesc('id');

        $keys = $this->paginated($query, self::PER_PAGE);
        $positions = GamesKeys::positionsFor($keys->getCollection()->filter(
            fn (GamesKeys $key): bool => $key->status === GameKeyStatus::AVAILABLE,
        ));

        return Inertia::render('Seller/Keys/Index', [
            'keys' => $keys->through(fn (GamesKeys $key): array => [
                'id' => $key->id,
                'game_id' => $key->game_id,
                'game_name' => $key->game->name,
                'game_image' => $key->game->image,
                'launcher' => $key->launcher->value,
                'launcher_label' => $key->launcher->label(),
                'price' => $key->price === null ? null : (float) $key->price,
                'promotion' => $key->promotion,
                'status' => $key->status->value,
                'created_at' => $key->created_at?->toIso8601String(),
                'can_change' => $key->canBeChanged(),
                'position' => $positions[$key->id]['position'] ?? null,
                'offers_count' => $positions[$key->id]['total'] ?? null,
            ]),
            'filters' => ['status' => $status],
            'launchers' => Launcher::options(),
        ]);
    }

    public function store(StoreGameKeyRequest $request): RedirectResponse
    {
        try {
            $request->user()->gameKeys()->create([
                ...$request->validated(),
                'status' => GameKeyStatus::AVAILABLE,
            ]);
        } catch (UniqueConstraintViolationException) {
            // Deux dépôts simultanés du même code : l'index tranche.
            throw ValidationException::withMessages(['code' => StoreGameKeyRequest::DUPLICATE_MESSAGE]);
        }

        return back()->with('success', 'Clé ajoutée.');
    }

    public function update(UpdateGameKeyRequest $request, GamesKeys $gameKey, GameKeyInventory $inventory): RedirectResponse
    {
        $updated = $inventory->update($gameKey, [
            'launcher' => $request->validated('launcher'),
            'price' => $request->validated('price'),
            'promotion' => $request->validated('promotion'),
        ]);

        return $updated
            ? back()->with('success', 'Clé modifiée.')
            : back()->with('error', self::LOCKED_MESSAGE);
    }

    public function destroy(GamesKeys $gameKey, GameKeyInventory $inventory): RedirectResponse
    {
        Gate::authorize('delete', $gameKey);

        return $inventory->withdraw($gameKey)
            ? back()->with('success', 'Clé retirée de la vente.')
            : back()->with('error', self::LOCKED_MESSAGE);
    }
}
