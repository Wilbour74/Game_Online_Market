<?php

namespace App\Http\Controllers;

use App\Enums\Launcher;
use App\Enums\SellerType;
use App\Http\Requests\CatalogRequest;
use App\Http\Requests\GameShowRequest;
use App\Models\Games;
use App\Models\GamesKeys;
use App\Models\GameType;
use App\Models\SellerProfile;
use App\Services\GameTasteProfile;
use App\Services\SellerReputation;
use App\Services\ServiceFee;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class GamesController extends Controller
{
    private const PER_PAGE = 12;

    /** Réduction relative, nulle sans prix CheapShark ou sans offre. */
    private const DISCOUNT_SQL = '(games.initial_price - offers.lowest_key_price) / NULLIF(games.initial_price, 0)';

    public function index(CatalogRequest $request, GameTasteProfile $tastes): Response
    {
        $canFilterDiscount = Games::query()->whereNotNull('initial_price')->exists();
        $filters = $this->withoutUnavailableDiscount($request->filters(), $canFilterDiscount);

        // Genres visités, pour la recommandation intelligente.
        if ($request->user() !== null && $filters['genres'] !== []) {
            $tastes->recordGenreViews($request->user(), $filters['genres']);
        }

        $games = $this->catalog($filters['launchers'])
            ->with('types')
            ->when($filters['search'], fn (Builder $query, string $search) => $query
                ->whereContains('games.name', $search))
            ->when($filters['names'], fn (Builder $query, array $names) => $query
                ->whereIn('games.name', $names))
            ->when($filters['genres'], fn (Builder $query, array $genres) => $query->ofGenres($genres))
            ->when($filters['price_min'] !== null, fn (Builder $query) => $query
                ->lowestPriceAtLeast($filters['price_min']))
            ->when($filters['price_max'] !== null, fn (Builder $query) => $query
                ->lowestPriceAtMost($filters['price_max']))
            // Les offres sont déjà restreintes aux launchers choisis : un jeu
            // passe s'il lui en reste au moins une, sur l'un d'eux (OU).
            ->when($filters['in_stock'] || $filters['launchers'] !== [], fn (Builder $query) => $query
                ->where('offers.available_keys_count', '>', 0))
            ->when($filters['discounted'], fn (Builder $query) => $query->discounted())
            ->tap(fn (Builder $query) => $this->sort($query, $filters['sort']))
            // Au-delà de la dernière page : page vide, comme `paginate` par défaut.
            ->paginate(self::PER_PAGE)
            // Seulement les filtres validés : un paramètre inconnu ne se propage pas.
            ->appends($this->query($filters));

        $this->withLaunchers($games->getCollection(), $filters['launchers']);

        return Inertia::render('Games/Index', [
            'games' => $games,
            'filters' => $filters,
            'genres' => GameType::query()
                ->whereHas('games')
                ->orderBy('name')
                ->get(['slug', 'name']),
            'launchers' => Launcher::options(),
            'can_filter_discount' => $canFilterDiscount,
            'service_fee_enabled' => ServiceFee::enabled(),
            'price_bounds' => $this->priceBounds($filters['launchers']),
        ]);
    }

    public function show(GameShowRequest $request, Games $game, SellerReputation $reputation, GameTasteProfile $tastes): Response
    {
        $game->load('types');

        // Jeux consultés, pour la recommandation intelligente.
        if ($request->user() !== null) {
            $tastes->recordGameView($request->user(), $game);
        }

        $offers = $game->keys()
            ->cheapestOffers()
            // Colonnes publiques seulement : ni identité, ni IBAN, ni téléphone.
            ->with([
                'user:id,role,anonymized_at',
                'user.sellerProfile:id,user_id,type,firstname,lastname,birth_date,pseudo,company_name,siren,contact_email,address_line,postal_code,city,phone,identity_document_path,iban,commitments_accepted_at',
            ])
            ->get(['id', 'game_id', 'user_id', 'launcher', 'price', 'promotion']);

        // Les launchers demandés par le catalogue, s'il en reste au jeu : sans
        // offre sur eux, la fiche montre tout, comme sans filtre.
        $requested = array_values(array_filter(
            $request->launchers(),
            fn (Launcher $launcher): bool => $offers->contains(fn (GamesKeys $key): bool => $key->launcher === $launcher),
        ));

        // Leurs offres passent en tête, chacune dans l'ordre du prix : la
        // première reste la moins chère de celles que le filtre retient. Le tri
        // est stable, l'ordre prix puis id de la requête est conservé.
        $offers = $offers
            ->sortBy(fn (GamesKeys $key): int => $requested === [] || in_array($key->launcher, $requested, true) ? 0 : 1)
            ->values();

        $matching = $requested === []
            ? $offers->count()
            : $offers->filter(fn (GamesKeys $key): bool => in_array($key->launcher, $requested, true))->count();

        $sellers = $offers->map(fn (GamesKeys $key) => $key->user?->sellerProfile)->filter();

        // Note et ventes de tous les vendeurs de la fiche, en une requête.
        $reputations = $reputation->forSellers($offers->pluck('user_id'));

        $offers = $offers->map(function (GamesKeys $key) use ($requested, $reputations): array {
            $promotion = (int) ($key->promotion ?? 0);
            $paidPrice = round((float) $key->price * (100 - $promotion) / 100, 2);

            return [
                'id' => $key->id,
                'seller' => $key->user?->sellerPublicName() ?? 'GGDeals',
                // Le stock ggdeals n'a pas de vendeur à noter.
                'seller_reputation' => $key->user_id === null ? null : ($reputations[$key->user_id] ?? null),
                'launcher' => $key->launcher->value,
                'launcher_label' => $key->launcher->label(),
                'seller_type' => $this->sellerType($key),
                // Renvoie à l'encart « Qui vend ? » d'un vendeur pro.
                'seller_ref' => $this->showsSellerBox($key->user?->sellerProfile) ? $key->user->sellerProfile->publicRef() : null,
                'price' => (float) $key->price,
                'promotion' => $promotion,
                'paid_price' => $paidPrice,
                // Frais par clé et prix final, calculés côté serveur : la fiche les montre sans clic.
                'service_fee' => ServiceFee::for($paidPrice),
                'final_price' => ServiceFee::priceWithFee($paidPrice),
                'matches_filter' => $requested === [] || in_array($key->launcher, $requested, true),
                'available' => true,
            ];
        });

        return Inertia::render('Games/Show', [
            'game' => [
                'id' => $game->id,
                'name' => $game->name,
                'image' => $game->image,
                'steam_id' => $game->steam_id,
                'steam_url' => $game->steam_id
                    ? 'https://store.steampowered.com/app/'.$game->steam_id
                    : null,
                'initial_price' => $game->initial_price === null ? null : (float) $game->initial_price,
                // Launchers des offres en vente, dans l'ordre d'affichage.
                'launchers' => array_map(
                    fn (Launcher $launcher): array => $launcher->toOption(),
                    Launcher::sorted($offers->pluck('launcher')),
                ),
                'types' => $game->types->map(fn (GameType $type): array => [
                    'name' => $type->name,
                ])->values(),
            ],
            'offers' => $offers,
            'professional_sellers' => $this->professionalSellers($sellers),
            // Filtre du catalogue appliqué à la fiche, ou null sans filtre.
            'launcher_filter' => $requested === [] ? null : [
                'launchers' => array_map(fn (Launcher $launcher): array => $launcher->toOption(), $requested),
                'matching_count' => $matching,
                'clear_url' => route('games.show', $game),
            ],
        ]);
    }

    /**
     * « Particulier » ou « Vendeur pro » : jamais l'identité. Un vendeur sans
     * profil (inscrit avant la vérification) est présenté comme un particulier.
     */
    /** Un brouillon ou un pro non validé n'a pas d'encart : il serait vide ou faux. */
    private function showsSellerBox(?SellerProfile $profile): bool
    {
        return $profile !== null && $profile->isProfessional() && $profile->isComplete();
    }

    private function sellerType(GamesKeys $key): string
    {
        if ($key->user === null) {
            return 'Stock plateforme';
        }

        return ($key->user->sellerProfile?->type ?? SellerType::INDIVIDUAL)->label();
    }

    /**
     * L'encart « Qui vend ? » : les coordonnées des seuls vendeurs pros qui ont
     * une offre sur cette fiche, une fois chacun (obligation de l'article 30 du DSA).
     *
     * @param  \Illuminate\Support\Collection<int, SellerProfile>  $profiles
     * @return list<array<string, int|string>>
     */
    private function professionalSellers($profiles): array
    {
        return $profiles
            ->filter(fn (SellerProfile $profile): bool => $this->showsSellerBox($profile))
            ->unique('id')
            ->map(fn (SellerProfile $profile): array => [
                'ref' => $profile->publicRef(),
                'company_name' => $profile->company_name,
                'address' => "{$profile->address_line}, {$profile->postal_code} {$profile->city}",
                'siren' => $profile->siren,
                'contact_email' => $profile->contact_email,
                'commitment' => SellerProfile::COMMITMENT,
            ])
            ->values()
            ->all();
    }

    /**
     * Sans aucun `initial_price`, la page ne propose ni le filtre « En réduction »
     * ni le tri par réduction : une URL qui les demande quand même est servie
     * sans eux, plutôt que par une liste vide impossible à réinitialiser.
     *
     * @param  array{search: ?string, genres: list<string>, names: list<string>, launchers: list<string>, price_min: ?float, price_max: ?float, in_stock: bool, discounted: bool, sort: ?string}  $filters
     * @return array{search: ?string, genres: list<string>, names: list<string>, launchers: list<string>, price_min: ?float, price_max: ?float, in_stock: bool, discounted: bool, sort: ?string}
     */
    private function withoutUnavailableDiscount(array $filters, bool $canFilterDiscount): array
    {
        if ($canFilterDiscount) {
            return $filters;
        }

        $filters['discounted'] = false;

        if ($filters['sort'] === 'discount_desc') {
            $filters['sort'] = null;
        }

        return $filters;
    }

    /**
     * Paramètres d'URL des filtres normalisés, pour les liens de pagination.
     *
     * @param  array{search: ?string, genres: list<string>, names: list<string>, launchers: list<string>, price_min: ?float, price_max: ?float, in_stock: bool, discounted: bool, sort: ?string}  $filters
     * @return array<string, string|int|float|list<string>>
     */
    private function query(array $filters): array
    {
        return array_filter([
            'search' => $filters['search'],
            'genres' => $filters['genres'] === [] ? null : $filters['genres'],
            'names' => $filters['names'] === [] ? null : $filters['names'],
            'launchers' => $filters['launchers'] === [] ? null : $filters['launchers'],
            'price_min' => $filters['price_min'],
            'price_max' => $filters['price_max'],
            'in_stock' => $filters['in_stock'] ? 1 : null,
            'discounted' => $filters['discounted'] ? 1 : null,
            'sort' => $filters['sort'],
        ], fn (mixed $value): bool => $value !== null);
    }

    /**
     * Les jeux avec leurs offres en vente : nombre de clés et prix payé le plus
     * bas. Une seule agrégation, jointe, sert à l'affichage, aux filtres et aux
     * tris. Un jeu sans offre garde un prix nul.
     *
     * Avec le filtre « Launcher d'activation », seules les offres de ces
     * launchers comptent : le nombre d'offres, le prix « à partir de », le
     * filtre sur le prix et les tris décrivent ce que l'acheteur peut activer.
     *
     * @param  list<string>  $launchers
     * @return Builder<Games>
     */
    private function catalog(array $launchers = []): Builder
    {
        return Games::query()
            ->leftJoinSub(GamesKeys::offersByGame($launchers), 'offers', 'offers.game_id', '=', 'games.id')
            ->select('games.*')
            ->selectRaw('COALESCE(offers.available_keys_count, 0) as available_keys_count')
            ->addSelect('offers.lowest_key_price');
    }

    /**
     * Launchers disponibles pour chaque jeu de la page (« Steam · GOG » sur la
     * carte), en une requête quelle que soit la taille de la page. Mêmes offres
     * que l'agrégation : en vente, et des launchers filtrés s'il y en a.
     *
     * @param  Collection<int, Games>  $games
     * @param  list<string>  $launchers
     */
    private function withLaunchers(Collection $games, array $launchers): void
    {
        if ($games->isEmpty()) {
            return;
        }

        $byGame = GamesKeys::query()
            ->onSale()
            ->whereIn('game_id', $games->modelKeys())
            ->when($launchers !== [], fn (Builder $query) => $query->whereIn('launcher', $launchers))
            ->distinct()
            ->toBase()
            ->get(['game_id', 'launcher'])
            ->groupBy('game_id');

        $games->each(fn (Games $game) => $game->setAttribute('launchers', array_map(
            fn (Launcher $launcher): array => $launcher->toOption(),
            Launcher::sorted($byGame->get($game->id, collect())->pluck('launcher')),
        )));
    }

    /**
     * Chaque tri finit par l'`id`, pour un ordre stable d'une page à l'autre.
     * Les valeurs nulles (sans offre, sans réduction calculable) sont rangées
     * en dernier explicitement : SQLite et MySQL ne les placent pas pareil.
     */
    private function sort(Builder $query, ?string $sort): void
    {
        match ($sort) {
            // En minuscules : SQLite compare sinon en binaire (« Zelda » avant
            // « alien »), alors que la collation MySQL ignore la casse.
            'name_asc' => $query->orderByRaw('LOWER(games.name) asc')->orderBy('games.id'),
            'name_desc' => $query->orderByRaw('LOWER(games.name) desc')->orderBy('games.id'),
            'price_asc' => $this->nullsLast($query, 'offers.lowest_key_price', 'asc'),
            'price_desc' => $this->nullsLast($query, 'offers.lowest_key_price', 'desc'),
            'discount_desc' => $this->nullsLast($query, self::DISCOUNT_SQL, 'desc'),
            'newest' => $query->orderByDesc('games.created_at')->orderByDesc('games.id'),
            default => $query->orderBy('games.id'),
        };
    }

    private function nullsLast(Builder $query, string $expression, string $direction): void
    {
        $query->orderByRaw("CASE WHEN {$expression} IS NULL THEN 1 ELSE 0 END")
            ->orderByRaw("{$expression} {$direction}")
            ->orderBy('games.id');
    }

    /**
     * Prix le plus bas et le plus haut parmi les jeux en vente, pour guider la
     * saisie : ce sont les bornes utiles au filtre sur le prix le plus bas.
     * Avec un filtre launcher, ce sont les prix de ces launchers, ceux que le
     * filtre sur le prix compare.
     *
     * @param  list<string>  $launchers
     * @return array{min: ?float, max: ?float}
     */
    private function priceBounds(array $launchers = []): array
    {
        $bounds = DB::query()
            ->fromSub(GamesKeys::offersByGame($launchers), 'offers')
            ->selectRaw('MIN(lowest_key_price) as min_price, MAX(lowest_key_price) as max_price')
            ->first();

        return [
            'min' => $bounds?->min_price === null ? null : (float) $bounds->min_price,
            'max' => $bounds?->max_price === null ? null : (float) $bounds->max_price,
        ];
    }
}
