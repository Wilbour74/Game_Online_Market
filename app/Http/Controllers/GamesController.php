<?php

namespace App\Http\Controllers;

use App\Enums\StatusEnum;
use App\Models\Games;
use Illuminate\Database\Eloquent\Builder;
use Inertia\Inertia;

class GamesController extends Controller
{
    public function index()
    {
        $availableKeys = fn (Builder $query) => $query
            ->where('status', StatusEnum::AWAINTING_PAYMENT->value)
            ->whereNull('user_id')
            ->whereNotNull('price');

        $games = Games::query()
            ->with('types')
            ->withCount(['keys as available_keys_count' => $availableKeys])
            ->withMin(['keys as lowest_key_price' => $availableKeys], 'price')
            ->orderBy('id')
            ->paginate(10);

        return Inertia::render('Games/Index', [
            'games' => $games,
        ]);
    }
}
