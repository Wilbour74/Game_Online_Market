<?php

namespace App\Models;

use Database\Factories\GamesFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Games extends Model
{
    /** @use HasFactory<GamesFactory> */
    use HasFactory;

    protected $fillable = ['licence', 'name', 'image', 'steam_id', 'initial_price'];

    /** Tags RAWG : lus par le conseiller IA, inutiles aux pages du catalogue. */
    protected $hidden = ['tags'];

    protected function casts(): array
    {
        return [
            'steam_id' => 'integer',
            'initial_price' => 'decimal:2',
            'tags' => 'array',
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

    /**
     * Jeux d'au moins un genre parmi les slugs donnés.
     *
     * @param  Builder<Games>  $query
     * @param  list<string>  $slugs
     */
    public function scopeOfGenres(Builder $query, array $slugs): void
    {
        $query->whereHas('types', fn (Builder $types) => $types->whereIn('slug', $slugs));
    }

    /**
     * Filtres sur le prix payé le plus bas, à appliquer à une requête jointe à
     * `GamesKeys::offersByGame()` sous l'alias `offers`. La borne est convertie
     * en décimal : SQLite compare sinon un nombre au texte lié par PDO, et tout
     * nombre y est « plus petit ».
     *
     * @param  Builder<Games>  $query
     */
    public function scopeLowestPriceAtLeast(Builder $query, float $price): void
    {
        $query->whereRaw('offers.lowest_key_price >= CAST(? AS DECIMAL(10, 2))', [$price]);
    }

    /**
     * @param  Builder<Games>  $query
     */
    public function scopeLowestPriceAtMost(Builder $query, float $price): void
    {
        $query->whereRaw('offers.lowest_key_price <= CAST(? AS DECIMAL(10, 2))', [$price]);
    }

    /**
     * En réduction : une offre bat le prix CheapShark. Seule définition, celle
     * du filtre « En réduction » du catalogue et du tirage « Surprends-moi ».
     *
     * @param  Builder<Games>  $query
     */
    public function scopeDiscounted(Builder $query): void
    {
        $query->whereColumn('offers.lowest_key_price', '<', 'games.initial_price');
    }
}
