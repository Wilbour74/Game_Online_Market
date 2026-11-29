<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class GameType extends Model
{
    /** @use HasFactory<\Database\Factories\GameTypeFactory> */
    use HasFactory;

    protected $table = 'game_types';

    protected $fillable = ['name', 'slug'];

    public function games(): BelongsToMany
    {
        return $this->belongsToMany(Games::class, 'game_game_type', 'game_type_id', 'game_id');
    }
}
