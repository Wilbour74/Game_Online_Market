<?php

namespace Database\Seeders;

use App\Enums\GameKeyStatus;
use App\Enums\SellerStatus;
use App\Enums\StatusEnum;
use App\Enums\UserRole;
use App\Models\Games;
use App\Models\GamesKeys;
use App\Models\GameType;
use App\Models\Order;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Données de démonstration, sans dépendance à RAWG. Tous les comptes ont le mot
 * de passe `password`. Relancer le seeder ne crée rien de plus.
 */
class DemoDataSeeder extends Seeder
{
    private const GAMES = [
        'Neon Drift' => ['Course', 'Arcade'],
        'Les Royaumes Oubliés' => ['RPG', 'Aventure'],
        'Station Orbitale 7' => ['Simulation'],
        'Tactique Totale' => ['Stratégie'],
        'Ombres de Minuit' => ['Horreur', 'Aventure'],
        'Super Foot Manager' => ['Sport', 'Simulation'],
        'Pixel Quest' => ['Plateforme'],
        'Dernier Rempart' => ['Action'],
    ];

    private const ORDER_COUNT = 45;

    public function run(): void
    {
        // Le garde-fou est ici et pas seulement dans DatabaseSeeder :
        // `db:seed --class=DemoDataSeeder` créerait sinon un admin au mot de passe
        // connu sur n'importe quel environnement.
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('Les données de démonstration sont réservées aux environnements local et testing.');
        }

        if (User::query()->where('email', 'admin@ggdeals.test')->exists()) {
            return;
        }

        $buyer = $this->account('Alice', 'Acheteur', 'acheteur@ggdeals.test');
        $otherBuyer = $this->account('Bruno', 'Client', 'client@ggdeals.test');
        $this->account('Dana', 'Candidate', 'candidat@ggdeals.test', sellerStatus: SellerStatus::PENDING);
        $seller = $this->account('Victor', 'Vendeur', 'vendeur@ggdeals.test', UserRole::SELLER, SellerStatus::APPROVED);
        $otherSeller = $this->account('Sonia', 'Marchand', 'vendeuse@ggdeals.test', UserRole::SELLER, SellerStatus::APPROVED);
        $this->account('Ada', 'Admin', 'admin@ggdeals.test', UserRole::ADMIN);

        $games = $this->games();

        foreach ([$seller, $otherSeller, null] as $owner) {
            foreach ($games as $game) {
                $this->key($game, $owner, GameKeyStatus::AVAILABLE);
                $this->key($game, $owner, GameKeyStatus::AVAILABLE);
            }
        }

        foreach (range(1, self::ORDER_COUNT) as $index) {
            $paid = $index % 4 !== 0;
            $createdAt = now()->subDays(intdiv(($index - 1) * 90, self::ORDER_COUNT))->subMinutes(random_int(30, 600));
            $owners = collect([$seller, $otherSeller, null]);

            $keys = collect(range(1, random_int(1, 3)))->map(fn (): GamesKeys => $this->key(
                $games->random(),
                $owners->random(),
                $paid ? GameKeyStatus::SOLD : GameKeyStatus::RESERVED,
            ));

            $order = Order::factory()->create([
                'user_id' => ($index % 3 === 0 ? $otherBuyer : $buyer)->id,
                'total_price' => $keys->sum(fn (GamesKeys $key): float => $this->salePrice($key)),
                'status' => $paid ? StatusEnum::PAID : StatusEnum::AWAITING_PAYMENT,
                'paid_at' => $paid ? $createdAt->copy()->addMinutes(5) : null,
                'created_at' => $createdAt,
                'updated_at' => $createdAt,
            ]);

            $order->gameKeys()->attach($keys->mapWithKeys(fn (GamesKeys $key): array => [
                $key->id => ['unit_price' => $this->salePrice($key)],
            ])->all());
        }
    }

    private function account(
        string $firstname,
        string $lastname,
        string $email,
        UserRole $role = UserRole::USER,
        ?SellerStatus $sellerStatus = null,
    ): User {
        return User::factory()->create([
            'name' => "{$firstname} {$lastname}",
            'firstname' => $firstname,
            'lastname' => $lastname,
            'email' => $email,
            'role' => $role,
            'seller_status' => $sellerStatus,
            'seller_requested_at' => $sellerStatus === null ? null : now(),
        ]);
    }

    /**
     * @return Collection<int, Games>
     */
    private function games(): Collection
    {
        return collect(self::GAMES)->map(function (array $genres, string $name): Games {
            $game = Games::factory()->create([
                'licence' => 'DEMO-'.Str::slug($name),
                'name' => $name,
            ]);

            $game->types()->attach(collect($genres)->map(fn (string $genre): int => GameType::query()->firstOrCreate(
                ['name' => $genre],
                ['slug' => Str::slug($genre)],
            )->id)->all());

            return $game;
        })->values();
    }

    private function key(Games $game, ?User $owner, GameKeyStatus $status): GamesKeys
    {
        return GamesKeys::factory()->create([
            'game_id' => $game->id,
            'user_id' => $owner?->id,
            'status' => $status,
            'price' => random_int(500, 6000) / 100,
            'promotion' => random_int(0, 2) === 0 ? random_int(1, 8) * 10 : null,
        ]);
    }

    private function salePrice(GamesKeys $key): float
    {
        return round((float) $key->price * (100 - (int) $key->promotion) / 100, 2);
    }
}
