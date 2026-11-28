<?php

namespace Database\Seeders;

use App\Enums\GameKeyStatus;
use App\Enums\Launcher;
use App\Enums\SellerStatus;
use App\Enums\StatusEnum;
use App\Enums\UserRole;
use App\Models\Games;
use App\Models\GamesKeys;
use App\Models\Order;
use App\Models\SellerProfile;
use App\Models\User;
use App\Services\UserAccountService;
use App\Support\WithdrawalWaiver;
use Carbon\CarbonImmutable;
use Database\Factories\SellerProfileFactory;
use Database\Seeders\Concerns\SeedsDemoData;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Comptes, offres des vendeurs et commandes de démonstration, construits sur le
 * catalogue RAWG et le stock ggdeals déjà en base. Tous les comptes ont le mot
 * de passe `password`.
 *
 * Tout est créé dans une seule transaction : une panne ne laisse ni compte ni
 * commande à moitié créés. Avant d'écrire, la seed cherche sa marque (voir
 * SEED_MARK) : relancer ne crée donc rien de plus.
 */
class DemoDataSeeder extends Seeder
{
    use SeedsDemoData;

    /**
     * Le stock est vendu au prix CheapShark majoré de 10 % par GenerateGameKeysJob :
     * le prix CheapShark s'en déduit, sans nouvel appel à l'API.
     */
    private const STOCK_MARGIN = 1.10;

    /** Commandes créées par un passage, dont au moins 60 dans les 90 derniers jours. */
    private const MIN_ORDERS = 66;

    /**
     * Code fictif posé sur une clé vendue du stock : il signe un passage complet.
     * L'application ne modifie ni ne supprime une clé vendue, et la fermeture
     * d'un compte garde ses ventes : contrairement aux e-mails ou aux comptes
     * anonymisés, aucune action normale du site ne peut effacer cette marque.
     */
    public const SEED_MARK = 'GGDEALS-DEMO-SEED-0001';

    private const HISTORY_DAYS = 90;

    /** PDF d'une page, sans aucune donnée réelle : la pièce d'identité fictive de la démo. */
    private const DEMO_DOCUMENT = "%PDF-1.1
1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj
2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj
3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 300 120]/Contents 4 0 R/Resources<</Font<</F1 5 0 R>>>>>>endobj
4 0 obj<</Length 66>>stream
BT /F1 14 Tf 20 60 Td (PIECE D'IDENTITE FICTIVE - DEMO) Tj ET
endstream
endobj
5 0 obj<</Type/Font/Subtype/Type1/BaseFont/Helvetica>>endobj
trailer<</Root 1 0 R/Size 6>>
%%EOF";

    /**
     * Launchers des offres des vendeurs, à tour de rôle : Steam reste le plus
     * courant, et les offres en vente de « vendeur@ » couvrent déjà les cinq
     * launchers (filtre du catalogue, guide d'activation). Le stock ggdeals
     * reste sur Steam, comme GenerateGameKeysJob.
     *
     * @var list<Launcher>
     */
    private const SELLER_LAUNCHERS = [
        Launcher::STEAM,
        Launcher::EPIC,
        Launcher::STEAM,
        Launcher::GOG,
        Launcher::EA,
        Launcher::STEAM,
        Launcher::UBISOFT,
    ];

    /** @var array<string, User> */
    private array $users = [];

    /** @var Collection<int, Games> */
    private Collection $games;

    /** @var Collection<int, Games> */
    private Collection $stockGames;

    /** @var array<int, float> prix des clés du stock, par jeu */
    private array $stockPrices = [];

    /** @var array<int, float> prix de référence des vendeurs, par jeu */
    private array $referencePrices = [];

    /** @var array<string, int> curseurs de parcours des listes de jeux */
    private array $cursors = [];

    private int $sellerKeyCount = 0;

    private int $createdOrders = 0;

    private ?GamesKeys $markedKey = null;

    public function run(): void
    {
        $this->ensureDemoEnvironment();

        if ($this->alreadySeeded()) {
            $this->info('Comptes et commandes : déjà présents, rien à créer.');

            return;
        }

        $this->loadCatalogue();

        DB::transaction(function (): void {
            $this->accounts();
            $this->offers();
            $this->orders();
            $this->markedKey?->update(['code' => self::SEED_MARK]);

            // Par le service, pas à la main : l'anonymisation de la démo est
            // celle d'un vrai compte fermé (offres libres retirées, ventes gardées).
            app(UserAccountService::class)->close($this->users['ancien.vendeur@ggdeals.test']);
        });

        $this->info(sprintf(
            'Comptes et commandes : %d comptes, %d commandes, %d clés de vendeurs.',
            count($this->users),
            $this->createdOrders,
            GamesKeys::query()->whereNotNull('user_id')->count(),
        ));
    }

    private function alreadySeeded(): bool
    {
        return GamesKeys::codeExists(self::SEED_MARK);
    }

    private function loadCatalogue(): void
    {
        $games = GamesSeeder::catalogue();
        if ($games->isEmpty()) {
            throw new RuntimeException(
                'Seed interrompue : aucun catalogue de seed connu. La liste des jeux de la seed est gardée dans le cache : si les jeux sont en base, un php artisan cache:clear l’a effacée. Relance php artisan db:seed (ou --class=GamesSeeder).',
            );
        }

        $this->stockPrices = GamesKeys::query()
            ->whereNull('user_id')
            ->where('status', GameKeyStatus::AVAILABLE)
            ->whereIn('game_id', $games->modelKeys())
            ->groupBy('game_id')
            ->selectRaw('game_id, MAX(price) as price')
            ->toBase()
            ->pluck('price', 'game_id')
            ->map(fn ($price): float => (float) $price)
            ->all();

        if ($this->stockPrices === []) {
            throw new RuntimeException(
                'Seed interrompue : aucun jeu importé n’a de stock ggdeals. Crée-le d’abord avec php artisan db:seed (ou --class=GamesKeysSeeder).',
            );
        }

        $this->games = $this->spreadByPrimaryGenre($games);
        $this->stockGames = $this->games->filter(fn (Games $game): bool => isset($this->stockPrices[$game->id]))->values();
    }

    private function accounts(): void
    {
        $this->account('Test', 'User', 'test@example.com');
        $this->account('Alice', 'Acheteur', 'acheteur@ggdeals.test');
        $this->account('Bruno', 'Client', 'client@ggdeals.test');
        $this->account('Dana', 'Candidate', 'candidat@ggdeals.test', sellerStatus: SellerStatus::PENDING);
        $this->account('Rémi', 'Refusé', 'refuse@ggdeals.test', sellerStatus: SellerStatus::REJECTED);
        $this->account('Samuel', 'Suspendu', 'suspendu@ggdeals.test', suspended: true);
        $this->account('Victor', 'Vendeur', 'vendeur@ggdeals.test', UserRole::SELLER, SellerStatus::APPROVED);
        $this->account('Sonia', 'Marchand', 'vendeuse@ggdeals.test', UserRole::SELLER, SellerStatus::APPROVED);
        $this->account('Diane', 'Débutante', 'debutant@ggdeals.test', UserRole::SELLER, SellerStatus::APPROVED);
        $this->account('Omar', 'Ancien', 'ancien.vendeur@ggdeals.test', UserRole::SELLER, SellerStatus::APPROVED);
        $this->account('Ada', 'Admin', 'admin@ggdeals.test', UserRole::ADMIN);
        $this->account('Hugo', 'Admin', 'admin2@ggdeals.test', UserRole::ADMIN);

        $this->sellerProfiles();
    }

    /**
     * Inscriptions vendeur : « vendeuse@ » est pro (NeoKeys), « vendeur@ » un
     * particulier, « candidat@ » a un dossier pro complet en attente et
     * « refuse@ » un refus motivé. « debutant@ » reste volontairement sans
     * profil : c'est le vendeur d'avant l'inscription vérifiée, qui voit la
     * bannière et ne peut pas ajouter de clé. Les pièces d'identité sont de
     * simples PDF fictifs sur le disque privé.
     */
    private function sellerProfiles(): void
    {
        $this->profile('vendeur@ggdeals.test', SellerProfile::factory(), [
            'firstname' => 'Victor', 'lastname' => 'Vendeur', 'birth_date' => '1992-04-18',
            'address_line' => '8 rue des Tilleuls', 'postal_code' => '69003', 'city' => 'Lyon',
            'phone' => '0611223344', 'pseudo' => 'VictorKeys',
        ]);
        $this->profile('vendeuse@ggdeals.test', SellerProfile::factory()->professional(), [
            'firstname' => 'Sonia', 'lastname' => 'Marchand', 'birth_date' => '1987-09-02',
            'address_line' => '25 quai de la Fosse', 'postal_code' => '44000', 'city' => 'Nantes',
            'phone' => '0240112233', 'company_name' => 'NeoKeys', 'siren' => '732829320',
            'contact_email' => 'contact@neokeys.test',
        ]);
        $this->profile('ancien.vendeur@ggdeals.test', SellerProfile::factory(), [
            'firstname' => 'Omar', 'lastname' => 'Ancien', 'birth_date' => '1990-01-30',
            'address_line' => '3 impasse du Port', 'postal_code' => '13002', 'city' => 'Marseille',
            'phone' => '0622334455', 'pseudo' => 'OmarOld',
        ]);
        $this->profile('candidat@ggdeals.test', SellerProfile::factory()->professional(), [
            'commitments_accepted_at' => now()->subDays(10),
            'firstname' => 'Dana', 'lastname' => 'Candidate', 'birth_date' => '1995-11-12',
            'address_line' => '14 avenue Foch', 'postal_code' => '67000', 'city' => 'Strasbourg',
            'phone' => '0388112233', 'company_name' => 'Candidate Games', 'siren' => '356000000',
            'contact_email' => 'contact@candidate-games.test',
        ]);
        $this->profile('refuse@ggdeals.test', SellerProfile::factory()->draft(), [
            'firstname' => 'Rémi', 'lastname' => 'Refusé', 'pseudo' => 'RemiRefuse',
            'rejection_reason' => 'La pièce d\'identité est illisible : dépose un scan net et complet.',
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function profile(string $email, SellerProfileFactory $factory, array $attributes): void
    {
        $user = $this->users[$email];

        if ($user->sellerProfile()->exists()) {
            return;
        }

        $slug = Str::before($email, '@');
        $document = in_array($email, ['refuse@ggdeals.test'], true) ? null : "identity/demo-{$slug}.pdf";

        if ($document !== null) {
            Storage::disk(SellerProfile::DISK)->put($document, self::DEMO_DOCUMENT);
        }

        $factory->for($user)->create([
            'identity_document_path' => $document,
            ...$attributes,
        ]);
    }

    /**
     * Un compte déjà présent (ancienne seed, ou créé à la main) est repris tel
     * quel ; s'il ne joue plus son rôle dans la démo, la console le signale.
     */
    private function account(
        string $firstname,
        string $lastname,
        string $email,
        UserRole $role = UserRole::USER,
        ?SellerStatus $sellerStatus = null,
        bool $suspended = false,
    ): void {
        $existing = User::query()->where('email', $email)->first();
        if ($existing !== null) {
            $this->warnIfDifferent($existing, $role, $sellerStatus, $suspended);
        }

        $this->users[$email] = $existing ?? User::factory()->create([
            'name' => User::fullName($firstname, $lastname),
            'firstname' => $firstname,
            'lastname' => $lastname,
            'email' => $email,
            'role' => $role,
            'seller_status' => $sellerStatus,
            'seller_requested_at' => $sellerStatus === null ? null : now()->subDays(10),
            'suspended_at' => $suspended ? now()->subDays(3) : null,
        ]);
    }

    private function warnIfDifferent(User $user, UserRole $role, ?SellerStatus $sellerStatus, bool $suspended): void
    {
        $differences = array_filter([
            $user->role !== $role ? "rôle {$user->role->value} au lieu de {$role->value}" : null,
            $user->seller_status !== $sellerStatus
                ? sprintf('statut vendeur %s au lieu de %s', $user->seller_status->value ?? 'aucun', $sellerStatus->value ?? 'aucun')
                : null,
            $user->isSuspended() !== $suspended ? ($suspended ? 'non suspendu' : 'suspendu') : null,
        ]);

        if ($differences !== []) {
            $this->warn(sprintf(
                'Compte %s repris tel quel, mais %s : corrige-le à la main ou réinitialise la base (voir le README).',
                $user->email,
                implode(', ', $differences),
            ));
        }
    }

    /**
     * Offres encore en vente. Créées en dernier, elles arrivent en tête de
     * « Mes clés » de chaque vendeur : les retraits y sont possibles dès la
     * première page. Dans la page admin « Offres », le stock ggdeals, créé
     * juste avant, arrive en tête, et ses clés sont tout aussi retirables.
     */
    private function offers(): void
    {
        $counts = [
            'vendeur@ggdeals.test' => 12,
            'vendeuse@ggdeals.test' => 8,
            'debutant@ggdeals.test' => 3,
            // Retirées par l'anonymisation : seules ses ventes restent.
            'ancien.vendeur@ggdeals.test' => 4,
        ];

        foreach ($counts as $email => $count) {
            foreach (range(1, $count) as $index) {
                $this->sellerKey($this->nextGame('offers'), $this->users[$email], GameKeyStatus::AVAILABLE, CarbonImmutable::now()->subHours($index));
            }
        }
    }

    private function orders(): void
    {
        $seller = $this->users['vendeur@ggdeals.test'];
        $otherSeller = $this->users['vendeuse@ggdeals.test'];
        $formerSeller = $this->users['ancien.vendeur@ggdeals.test'];
        $buyer = $this->users['acheteur@ggdeals.test'];
        $otherBuyer = $this->users['client@ggdeals.test'];
        $admin = $this->users['admin@ggdeals.test'];
        $now = CarbonImmutable::now();

        // Une commande par jour sur les 6 derniers jours, qui mélange les deux
        // vendeurs et le stock : chacun a au moins 5 jeux vendus sur 7 jours.
        foreach (range(1, 6) as $day) {
            $this->order($day % 2 === 0 ? $buyer : $otherBuyer, $now->subDays($day)->setTime(14, 0), true, [$seller, $otherSeller, null]);
        }

        // Aujourd'hui, sans dépasser l'instant présent.
        $today = $now->subMinutes(40)->max($now->startOfDay());
        $this->order($buyer, $today, true, [$seller, null]);
        $this->order($admin, $today, true, [$otherSeller]);
        $this->order($otherBuyer, $today, false, [$seller]);
        $this->order($admin, $now->subDays(2), false, [$otherSeller, null]);

        // De part et d'autre du début de chaque période des statistiques.
        foreach ([7, 30, 90] as $period) {
            $start = $now->subDays($period - 1)->startOfDay();
            $this->order($buyer, $start->addMinutes(2), true, [$seller], paidAfterMinutes: 8);
            $this->order($buyer, $start->subMinutes(20), true, [$otherSeller], paidAfterMinutes: 10);
        }

        // Ventes du futur compte anonymisé : son acheteur doit garder sa clé.
        $this->order($buyer, $now->subDays(3), true, [$formerSeller, $seller]);
        $this->order($otherBuyer, $now->subDays(20), true, [$formerSeller]);
        $this->order($buyer, $now->subDays(60), true, [$formerSeller, null]);
        $this->order($otherBuyer, $now->subDays(5), false, [$formerSeller]);

        $this->fillHistory($now);
    }

    /**
     * Complète l'historique, réparti sur 90 jours, avec un quart de commandes en
     * attente et des acheteurs variés.
     */
    private function fillHistory(CarbonImmutable $now): void
    {
        $buyers = collect(['acheteur', 'client', 'candidat', 'refuse', 'suspendu', 'acheteur'])
            ->map(fn (string $name): User => $this->users["{$name}@ggdeals.test"]);
        $owners = [$this->users['vendeur@ggdeals.test'], $this->users['vendeuse@ggdeals.test'], null];
        // Seules comptent les commandes de ce passage : une base qui en contient
        // déjà, d'une ancienne seed par exemple, ne doit pas réduire l'historique.
        $missing = self::MIN_ORDERS - $this->createdOrders;

        for ($index = 0; $index < $missing; $index++) {
            $day = 1 + intdiv($index * (self::HISTORY_DAYS - 1), $missing);
            $lines = collect(range(1, random_int(1, 3)))->map(fn (): ?User => $owners[array_rand($owners)])->all();

            $this->order(
                $buyers[$index % $buyers->count()],
                $now->subDays($day)->setTime(random_int(8, 22), random_int(0, 59)),
                $index % 4 !== 0,
                $lines,
            );
        }
    }

    /**
     * Une clé par ligne, créée pour la commande : son statut suit celui de la
     * commande, et elle n'appartient à aucune autre. Le prix payé est le prix
     * remisé de la clé.
     *
     * @param  list<User|null>  $owners  vendeur de chaque ligne, null pour le stock ggdeals
     */
    private function order(User $buyer, CarbonImmutable $createdAt, bool $paid, array $owners, ?int $paidAfterMinutes = null): void
    {
        $status = $paid ? GameKeyStatus::SOLD : GameKeyStatus::RESERVED;
        $keys = collect($owners)->map(fn (?User $owner): GamesKeys => $owner === null
            ? $this->stockKey($this->nextStockGame(), $status, $createdAt)
            : $this->sellerKey($this->nextGame('sales'), $owner, $status, $createdAt));
        $lines = $keys->mapWithKeys(fn (GamesKeys $key): array => [$key->id => ['unit_price' => $this->salePrice($key)]]);

        $order = Order::factory()->create([
            'user_id' => $buyer->id,
            'total_price' => round($lines->sum('unit_price'), 2),
            'status' => $paid ? StatusEnum::PAID : StatusEnum::AWAITING_PAYMENT,
            'paid_at' => $paid ? $createdAt->addMinutes($paidAfterMinutes ?? random_int(1, 30))->min(now()) : null,
            'withdrawal_waived_at' => $paid ? $createdAt : null,
            'withdrawal_waiver_version' => $paid ? WithdrawalWaiver::VERSION : null,
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);

        $order->gameKeys()->attach($lines->all());
        $this->createdOrders++;

        if ($paid) {
            $this->markedKey ??= $keys->first(fn (GamesKeys $key): bool => $key->user_id === null);
        }
    }

    /**
     * Le stock vendu garde le prix du stock disponible du même jeu. Les clés
     * créées par GenerateGameKeysJob restent intactes : à la relance, le job les
     * retrouve toutes et met seulement leur prix à jour.
     */
    private function stockKey(Games $game, GameKeyStatus $status, CarbonImmutable $orderedAt): GamesKeys
    {
        return GamesKeys::factory()->create([
            'game_id' => $game->id,
            'user_id' => null,
            'launcher' => Launcher::STEAM,
            'status' => $status,
            'price' => $this->stockPrices[$game->id],
            'promotion' => null,
            'created_at' => $orderedAt->subDays(random_int(1, 20)),
            'updated_at' => $orderedAt,
        ]);
    }

    /**
     * Prix proche du prix CheapShark (± 15 %), avec une promotion de 5 à 80 %
     * sur une offre sur trois, et un launcher pris dans SELLER_LAUNCHERS.
     */
    private function sellerKey(Games $game, User $seller, GameKeyStatus $status, CarbonImmutable $createdAt): GamesKeys
    {
        $launcher = self::SELLER_LAUNCHERS[$this->sellerKeyCount % count(self::SELLER_LAUNCHERS)];
        $promoted = $this->sellerKeyCount++ % 3 === 0;
        $listedAt = $status === GameKeyStatus::AVAILABLE ? $createdAt : $createdAt->subDays(random_int(1, 20));

        return GamesKeys::factory()->create([
            'game_id' => $game->id,
            'user_id' => $seller->id,
            'launcher' => $launcher,
            'status' => $status,
            'price' => max(0.99, round($this->referencePrice($game) * random_int(85, 115) / 100, 2)),
            'promotion' => $promoted ? random_int(1, 16) * 5 : null,
            'created_at' => $listedAt,
            'updated_at' => $status === GameKeyStatus::AVAILABLE ? $listedAt : $createdAt,
        ]);
    }

    /**
     * Prix CheapShark du jeu, ou un prix plausible s'il n'en a pas.
     */
    private function referencePrice(Games $game): float
    {
        return $this->referencePrices[$game->id] ??= isset($this->stockPrices[$game->id])
            ? round($this->stockPrices[$game->id] / self::STOCK_MARGIN, 2)
            : random_int(499, 5999) / 100;
    }

    private function salePrice(GamesKeys $key): float
    {
        return round((float) $key->price * (100 - (int) $key->promotion) / 100, 2);
    }

    private function nextGame(string $cursor): Games
    {
        return $this->cycle($this->games, $cursor);
    }

    private function nextStockGame(): Games
    {
        return $this->cycle($this->stockGames, 'stock');
    }

    /**
     * @param  Collection<int, Games>  $games
     */
    private function cycle(Collection $games, string $cursor): Games
    {
        $index = $this->cursors[$cursor] ?? 0;
        $this->cursors[$cursor] = $index + 1;

        return $games[$index % $games->count()];
    }

    /**
     * Alterne les genres principaux (celui de plus petit identifiant, comme le
     * tableau de bord admin) : les premières ventes couvrent déjà tous les genres,
     * ce qui fait apparaître la part « Autres ».
     *
     * @param  EloquentCollection<int, Games>  $games
     * @return Collection<int, Games>
     */
    private function spreadByPrimaryGenre(EloquentCollection $games): Collection
    {
        $groups = $games->groupBy(fn (Games $game): int => (int) $game->types->min('id'))->values();
        $spread = collect();

        for ($rank = 0; $spread->count() < $games->count(); $rank++) {
            foreach ($groups as $group) {
                if (isset($group[$rank])) {
                    $spread->push($group[$rank]);
                }
            }
        }

        return $spread;
    }
}
