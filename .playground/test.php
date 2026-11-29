<?php

use App\Models\Games;

$games = Games::with('types')->paginate(10);

foreach ($games as $game) {
    echo $game->name . ': ' . $game->types->pluck('name')->join(', ') . PHP_EOL;
}