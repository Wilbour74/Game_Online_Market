<?php

namespace App\Http\Controllers\Seller;

use App\Http\Controllers\Controller;
use App\Http\Requests\SearchRequest;
use App\Models\Games;
use Illuminate\Http\JsonResponse;

class GameSearchController extends Controller
{
    private const LIMIT = 10;

    public function __invoke(SearchRequest $request): JsonResponse
    {
        $search = $request->validated('q');

        if ($search === null) {
            return response()->json([]);
        }

        return response()->json(
            Games::query()
                ->whereContains('name', $search)
                ->orderBy('name')
                ->limit(self::LIMIT)
                ->get(['id', 'name']),
        );
    }
}
