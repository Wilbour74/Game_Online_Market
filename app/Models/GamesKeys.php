<?php

namespace App\Models;

use App\Enums\GameKeyStatus;
use App\Enums\KeyReportStatus;
use App\Enums\Launcher;
use Database\Factories\GamesKeysFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;

class GamesKeys extends Model
{
    /** @use HasFactory<GamesKeysFactory> */
    use HasFactory;

    protected $table = 'game_key';

    protected $fillable = [
        'code',
        'status',
        'user_id',
        'game_id',
        'launcher',
        'promotion',
        'price',
    ];

    protected $hidden = ['code', 'code_hash'];

    protected function casts(): array
    {
        return [
            'code' => 'encrypted',
            'status' => GameKeyStatus::class,
            'launcher' => Launcher::class,
            'promotion' => 'integer',
            'price' => 'decimal:2',
        ];
    }

    /**
     * Forme canonique d'un code : `abcd-1234`, `ABCD 1234` et `abcd_1234` sont
     * la même clé. Seuls comptent les lettres, leurs accents et les chiffres :
     * tout le reste (espaces, tirets, signe moins, soulignés, ponctuation,
     * caractères invisibles ou de contrôle) est retiré, sans liste à tenir à
     * jour. Les lettres modificatrices (\p{Lm}, comme `ー`) servent de traits et
     * sont retirées aussi. Pas de NFKC : `intl` n'est pas garanti partout et un
     * hash ne doit pas varier selon l'environnement. La migration de chiffrement
     * embarque une copie de cette règle.
     */
    public static function normalizeCode(string $code): string
    {
        return mb_strtoupper((string) preg_replace('/[^\p{Lu}\p{Ll}\p{Lt}\p{Lo}\p{M}\p{N}]+/u', '', $code));
    }

    /**
     * Empreinte du code normalisé. Le code chiffré ne pouvant pas être indexé,
     * c'est elle qui garantit l'unicité sur la plateforme.
     */
    public static function hashCode(string $code): string
    {
        return hash_hmac('sha256', static::normalizeCode($code), (string) config('app.key'));
    }

    public static function codeExists(string $code): bool
    {
        return static::query()->where('code_hash', static::hashCode($code))->exists();
    }

    /**
     * Le hash est posé ici plutôt que dans un événement de modèle : il doit
     * rester à jour même quand les événements sont coupés (seeders).
     */
    public function setAttribute($key, $value)
    {
        $result = parent::setAttribute($key, $value);

        if ($key === 'code') {
            $this->attributes['code_hash'] = $value === null ? null : static::hashCode($value);
        }

        return $result;
    }

    /**
     * Une clé rattachée à une ligne de commande ne doit plus changer, même si
     * son statut est resté `available` (données antérieures à la migration).
     * Les listes préchargent `orders_exists` avec `withExists('orders')`.
     */
    public function canBeChanged(): bool
    {
        return $this->status === GameKeyStatus::AVAILABLE
            && ! ($this->orders_exists ?? $this->orders()->exists());
    }

    /**
     * En vente : clé disponible, avec un prix, du stock ggdeals ou d'un vendeur
     * qui n'est ni suspendu ni anonymisé. Seule définition, partagée par
     * l'affichage du catalogue et par ses filtres.
     *
     * @param  Builder<GamesKeys>  $query
     */
    public function scopeOnSale(Builder $query): void
    {
        $query->where($query->qualifyColumn('status'), GameKeyStatus::AVAILABLE)
            ->whereNotNull($query->qualifyColumn('price'))
            ->where(fn (Builder $owner) => $owner
                ->whereNull($query->qualifyColumn('user_id'))
                ->orWhereHas('user', fn (Builder $user) => $user
                    ->whereNull('suspended_at')
                    ->whereNull('anonymized_at')));
    }

    /**
     * Clés comptées dans les ventes d'un vendeur : les clés vendues, hors clés
     * remboursées à la suite d'un litige. Seule définition, partagée par le
     * nombre de ventes de la fiche jeu et de l'espace vendeur ; `SalesStatistics`
     * applique la même règle aux revenus.
     *
     * @param  Builder<GamesKeys>  $query
     */
    public function scopeCountedAsSales(Builder $query): void
    {
        $query->where($query->qualifyColumn('status'), GameKeyStatus::SOLD)
            ->whereDoesntHave('keyReports', fn (Builder $report) => $report->where('status', KeyReportStatus::REFUNDED));
    }

    /**
     * Offres en vente, de la moins chère (prix payé) à la plus chère, à prix égal
     * la plus ancienne d'abord : la première est la « meilleure offre » de la
     * fiche et du tirage « Surprends-moi ». Avec des launchers, seules leurs
     * offres comptent.
     *
     * @param  Builder<GamesKeys>  $query
     * @param  list<string>  $launchers  vide pour tous les launchers
     */
    public function scopeCheapestOffers(Builder $query, array $launchers = []): void
    {
        $query->onSale()
            ->when($launchers !== [], fn (Builder $offers) => $offers->whereIn($offers->qualifyColumn('launcher'), $launchers))
            ->orderByRaw(static::paidPriceSql().' asc')
            ->orderBy($query->qualifyColumn('id'));
    }

    /**
     * Prix payé, promotion déduite : même calcul que `unit_price` à la commande.
     * Colonnes qualifiées : l'expression reste juste dans une jointure.
     */
    public static function paidPriceSql(): string
    {
        return 'ROUND(game_key.price * (100 - COALESCE(game_key.promotion, 0)) / 100, 2)';
    }

    /**
     * Position de chaque clé donnée parmi les offres en vente du même jeu et du
     * même launcher, au prix payé croissant. À prix égal, la plus ancienne
     * passe devant (`created_at`, puis `id`). Une seule requête, quel que soit
     * le nombre de clés : les rangs viennent de fonctions de fenêtre, calculées
     * sur les offres des couples jeu/launcher de la page, puis réduites aux
     * clés demandées. Une clé qui n'est pas en vente n'a pas de position.
     *
     * @param  iterable<GamesKeys>  $keys
     * @return array<int, array{position: int, total: int}> indexé par id de clé
     */
    public static function positionsFor(iterable $keys): array
    {
        $ids = [];
        $games = [];
        $launchers = [];

        foreach ($keys as $key) {
            $ids[] = $key->id;
            $games[$key->game_id] = true;
            $launchers[$key->launcher->value] = true;
        }

        if ($ids === []) {
            return [];
        }

        $partition = 'PARTITION BY game_key.game_id, game_key.launcher';

        $ranked = static::query()
            ->onSale()
            ->whereIn('game_key.game_id', array_keys($games))
            ->whereIn('game_key.launcher', array_keys($launchers))
            ->selectRaw('game_key.id')
            ->selectRaw("ROW_NUMBER() OVER ({$partition} ORDER BY ".static::paidPriceSql().', game_key.created_at, game_key.id) as position')
            ->selectRaw("COUNT(*) OVER ({$partition}) as total");

        $positions = [];

        foreach (DB::query()->fromSub($ranked, 'ranked')->whereIn('id', $ids)->get() as $row) {
            $positions[(int) $row->id] = ['position' => (int) $row->position, 'total' => (int) $row->total];
        }

        return $positions;
    }

    /**
     * Les offres en vente, regroupées par jeu : nombre de clés et prix payé le
     * plus bas. Jointe sous l'alias `offers`, elle sert à l'affichage, aux
     * filtres et aux tris du catalogue, comme au tirage « Surprends-moi ».
     *
     * @param  list<string>  $launchers  vide pour tous les launchers
     * @return Builder<GamesKeys>
     */
    public static function offersByGame(array $launchers = []): Builder
    {
        return static::query()
            ->onSale()
            ->when($launchers !== [], fn (Builder $query) => $query->whereIn('launcher', $launchers))
            ->select('game_id')
            ->selectRaw('COUNT(*) as available_keys_count')
            ->selectRaw('MIN('.static::paidPriceSql().') as lowest_key_price')
            ->groupBy('game_id');
    }

    /**
     * Efface les lignes des paiements abandonnés (annulés, expirés, échoués) de
     * ces clés : `release()` les garde, et la clé libérée ne pourrait plus être
     * supprimée (restrictOnDelete). Celles d'un paiement abouti restent : c'est
     * l'historique, et une clé payée ne se retire jamais.
     *
     * @param  iterable<int>  $keyIds
     */
    public static function forgetAbandonedCheckouts(iterable $keyIds): void
    {
        PaymentCheckoutItem::query()
            ->whereIn('game_key_id', collect($keyIds)->all())
            ->whereHas('checkout', fn (Builder $checkout) => $checkout->whereIn('status', ['canceled', 'expired', 'failed']))
            ->delete();
    }

    public function game(): BelongsTo
    {
        return $this->belongsTo(Games::class, 'game_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Le signalement le plus récent de la clé (un par code : un remplacement en
     * permet un nouveau).
     */
    public function keyReport(): HasOne
    {
        return $this->hasOne(KeyReport::class, 'game_key_id')->latestOfMany();
    }

    public function keyReports(): HasMany
    {
        return $this->hasMany(KeyReport::class, 'game_key_id');
    }

    public function orders(): BelongsToMany
    {
        return $this->belongsToMany(Order::class, 'products_orders', 'game_key_id', 'order_id');
    }
}
