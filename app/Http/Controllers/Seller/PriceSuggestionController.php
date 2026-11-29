<?php

namespace App\Http\Controllers\Seller;

use App\Enums\Launcher;
use App\Http\Controllers\Controller;
use App\Http\Requests\Seller\PriceSuggestionRequest;
use App\Models\Games;
use App\Services\PriceSuggester;
use Illuminate\Http\JsonResponse;

class PriceSuggestionController extends Controller
{
    public function __invoke(PriceSuggestionRequest $request, PriceSuggester $suggester): JsonResponse
    {
        return response()->json([
            'suggestion' => $suggester->suggest(
                Games::query()->findOrFail($request->validated('game_id')),
                Launcher::from($request->validated('launcher')),
                $request->user(),
            ),
        ]);
    }
}
