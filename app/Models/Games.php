<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Games extends Model
{
    /** @use HasFactory<\Database\Factories\GamesFactory> */
    use HasFactory;

    protected $fillable = ['licence', 'name', 'platforms'];

    protected function casts(): array
    {
        return [
            'platforms' => 'array',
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
