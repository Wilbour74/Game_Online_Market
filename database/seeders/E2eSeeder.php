<?php

namespace Database\Seeders;

use App\Enums\KeyReportStatus;
use App\Models\Games;
use App\Models\GamesKeys;
use App\Models\KeyReport;
use App\Models\KeyReportMessage;
use App\Models\Order;
use App\Models\SellerProfile;
use App\Models\User;
use App\Services\SaleNotifier;
use Database\Factories\UserFactory;
use Database\Seeders\Concerns\SeedsDemoData;
use Illuminate\Database\Seeder;

/**
 * Données fixes des tests Playwright (dossier e2e), sans appel réseau.
 * Tous les comptes ont le mot de passe `password`.
 */
class E2eSeeder extends Seeder
{
    use SeedsDemoData;

    public function run(SaleNotifier $notifier): void
    {
        $this->ensureDemoEnvironment();

        $this->user('acheteur@e2e.test', 'Acheteur');

        foreach (['Portal E2E' => 10, 'Hadès E2E' => 20] as $name => $price) {
            $game = Games::factory()->create(['name' => $name, 'initial_price' => $price * 2]);
            GamesKeys::factory()->create(['game_id' => $game->id, 'price' => $price]);
        }

        $this->user('admin@e2e.test', 'Admin', User::factory()->admin());
        $this->user('suspendu@e2e.test', 'Suspendu', User::factory()->suspended());
        $this->user('candidat@e2e.test', 'Candidat', User::factory()->pendingSeller());

        $seller = $this->user('vendeur@e2e.test', 'Vendeur', User::factory()
            ->sellerWithoutProfile()
            ->has(SellerProfile::factory()->state(['pseudo' => 'VendeurE2E']), 'sellerProfile'));
        $buyer = $this->user('client@e2e.test', 'Client');

        // Sans prix officiel : l'accueil et les promotions gardent les deux jeux ci-dessus.
        $game = Games::factory()->create(['name' => 'Celeste E2E']);
        GamesKeys::factory()->forSeller($seller)->create(['game_id' => $game->id, 'price' => 30]);

        // Une commande par usage : aucun scénario ne consomme les données d'un autre.
        // La première a 3 jours : la note du vendeur s'ouvre 2 jours après le paiement.
        $this->paidOrder($buyer, $seller, $game, 'E2E-CLE-SANS-LITIGE', paidDaysAgo: 3);
        $this->paidOrder($buyer, $seller, $game, 'E2E-CLE-LITIGE-VENDEUR', KeyReportStatus::OPEN);
        $this->paidOrder($buyer, $seller, $game, 'E2E-CLE-LITIGE-ADMIN', KeyReportStatus::SELLER_REPLIED);

        Order::query()->each(fn (Order $order) => $notifier->notifyOrder($order));
    }

    private function user(string $email, string $lastname, ?UserFactory $factory = null): User
    {
        return ($factory ?? User::factory())->create([
            'name' => "Test {$lastname}",
            'firstname' => 'Test',
            'lastname' => $lastname,
            'email' => $email,
        ]);
    }

    private function paidOrder(
        User $buyer,
        User $seller,
        Games $game,
        string $code,
        ?KeyReportStatus $report = null,
        int $paidDaysAgo = 0,
    ): void {
        $paidAt = now()->subDays($paidDaysAgo);
        $key = GamesKeys::factory()->forSeller($seller)->sold()->create([
            'game_id' => $game->id,
            'price' => 30,
            'code' => $code,
        ]);
        $order = Order::factory()->paid($paidAt)->create([
            'user_id' => $buyer->id,
            'created_at' => $paidAt,
            'total_price' => 31.5,
            'service_fee' => 1.5,
        ]);
        $order->gameKeys()->attach($key->id, ['unit_price' => 30]);

        if ($report === null) {
            return;
        }

        $dispute = KeyReport::factory()->withStatus($report)->create([
            'order_id' => $order->id,
            'game_key_id' => $key->id,
            'buyer_id' => $buyer->id,
            'seller_id' => $seller->id,
            'description' => 'Le code est refusé par Steam.',
        ]);

        if ($report === KeyReportStatus::SELLER_REPLIED) {
            $dispute->messages()->create([
                'author_id' => $seller->id,
                'author_role' => KeyReportMessage::SELLER,
                'body' => 'La clé fonctionnait avant la vente.',
            ]);
        }
    }
}
