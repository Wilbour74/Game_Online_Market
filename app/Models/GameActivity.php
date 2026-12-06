<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Une action d'un utilisateur connecté sur le catalogue : fiche de jeu ouverte
 * ou genre filtré. Sert seulement à la recommandation intelligente.
 */
class GameActivity extends Model
{
    public const GAME_VIEW = 'game_view';

    public const GENRE_VIEW = 'genre_view';

    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'type', 'game_id', 'game_type_id'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function game(): BelongsTo
    {
        return $this->belongsTo(Games::class, 'game_id');
    }

    public function genre(): BelongsTo
    {
        return $this->belongsTo(GameType::class, 'game_type_id');
    }
}
