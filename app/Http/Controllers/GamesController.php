<?php

namespace App\Http\Controllers;

use App\Models\Games;
use Inertia\Inertia;
use Illuminate\Http\Request;

class GamesController extends Controller
{
    public function index()
    {
        $games = Games::with('types')->paginate(10);
        return Inertia::render('Games/Index', [
            'games' => $games,
        ]);
    }
}
