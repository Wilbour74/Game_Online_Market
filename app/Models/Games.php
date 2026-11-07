<?php

namespace App\Models;

use Database\Factories\GamesFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Games extends Model
{
    /** @use HasFactory<GamesFactory> */
    use HasFactory;

    protected $fillable = ['licence', 'name', 'image', 'steam_id', 'initial_price'];

    protected function casts(): array
    {
        return [
            'steam_id' => 'integer',
            'initial_price' => 'decimal:2',
        ];
    }

    public function keys(): HasMany
    {
        return $this->hasMany(GamesKeys::class, 'game_id');
    }

    public function types(): BelongsToMany
    {
        return $this->belongsToMany(GameType::class, 'game_game_type', 'game_id', 'game_type_id');
    }
}
