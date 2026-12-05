<?php

namespace Tests\Feature;

use App\Enums\KeyReportStatus;
use App\Models\Games;
use App\Models\GamesKeys;
use App\Models\KeyReport;
use App\Models\Order;
use App\Models\SellerRating;
use App\Models\User;
use App\Services\SellerReputation;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Tests\Support\BuildsSales;
use Tests\TestCase;

class SellerRatingTest extends TestCase
{
    use BuildsSales, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Carbon::setTestNow('2026-11-28 12:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /**
     * Commande payée il y a $daysAgo jours, avec une clé vendue par vendeur
     * (null pour le stock ggdeals).
     *
     * @param  list<User|null>  $sellers
     */
    private function orderOf(User $buyer, array $sellers, float $daysAgo = 5): Order
    {
        $lines = array_map(
            fn (?User $seller): array => [
                GamesKeys::factory()->sold()->create(['user_id' => $seller?->id]),
                10.0,
            ],
            $sellers,
        );

        return $this->paidOrder($lines, now()->subDays($daysAgo), $buyer);
    }

    private function rate(User $buyer, Order $order, User $seller, array $data): TestResponse
    {
        return $this->actingAs($buyer)->put("/profile/orders/{$order->id}/ratings/{$seller->id}", $data);
    }

    /**
     * @param  list<int>  $scores
     */
    private function rated(User $seller, array $scores): void
    {
        foreach ($scores as $score) {
            $order = $this->orderOf(User::factory()->create(), [$seller]);
            SellerRating::query()->create([
                'seller_id' => $seller->id,
                'buyer_id' => $order->user_id,
                'order_id' => $order->id,
                'rating' => $score,
            ]);
        }
    }

    private function offerOf(User $seller, Games $game): GamesKeys
    {
        return GamesKeys::factory()->forSeller($seller)->create(['game_id' => $game->id]);
    }

    /**
     * @return array<string, mixed>
     */
    private function offerProps(Games $game, GamesKeys $offer): array
    {
        $offers = $this->props($this->get("/games/{$game->id}")->assertOk())['offers'];

        return collect($offers)->firstWhere('id', $offer->id);
    }

    // --- Noter -------------------------------------------------------------

    public function test_the_buyer_rates_each_seller_once_inside_the_window_and_a_second_submit_edits_the_note(): void
    {
        $buyer = User::factory()->create();
        [$first, $second] = User::factory()->seller()->count(2)->create()->all();
        $order = $this->orderOf($buyer, [$first, $second, $first]);

        $this->rate($buyer, $order, $first, ['rating' => 2, 'comment' => 'Moyen'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');
        $this->rate($buyer, $order, $first, ['rating' => 5, 'comment' => ''])->assertSessionHasNoErrors();
        $this->rate($buyer, $order, $second, ['rating' => 3])->assertSessionHasNoErrors();

        $this->assertSame(2, SellerRating::query()->count());
        $edited = SellerRating::query()->where('seller_id', $first->id)->sole();
        $this->assertSame(5, $edited->rating);
        $this->assertNull($edited->comment);
        $this->assertSame($buyer->id, $edited->buyer_id);

        // Validation de la note et du commentaire.
        foreach ([[], ['rating' => 6], ['rating' => 3.5]] as $data) {
            $this->rate($buyer, $order, $first, $data)->assertSessionHasErrors('rating');
        }
        $this->rate($buyer, $order, $first, ['rating' => 3, 'comment' => str_repeat('a', 501)])->assertSessionHasErrors('comment');
        $this->assertSame(5, $edited->fresh()->rating);

        // La page de commande dit si la note est verrouillée, ouverte ou close (pseudo public, jamais le nom du compte).
        $victor = User::factory()->seller()->create(['name' => 'Victor Vendeur']);
        $victor->sellerProfile->update(['pseudo' => 'VictorKeys']);
        $ratingState = fn (Order $o): array => $this->props($this->actingAs($buyer)->get("/profile/orders/{$o->id}")->assertOk())['order']['seller_ratings'][0];
        $locked = $ratingState($this->orderOf($buyer, [$victor], daysAgo: 1));
        $openOrder = $this->orderOf($buyer, [$victor], daysAgo: 10);
        $open = $ratingState($openOrder);
        $closed = $ratingState($this->orderOf($buyer, [$victor], daysAgo: 40));
        $this->assertSame(['locked', 'open', 'closed'], [$locked['state'], $open['state'], $closed['state']]);
        $this->assertSame('VictorKeys', $open['seller_name']);
        $this->rate($buyer, $openOrder, $victor, ['rating' => 4, 'comment' => 'Bien']);
        $this->assertSame([4, 'Bien'], [$ratingState($openOrder)['rating'], $ratingState($openOrder)['comment']]);

        // Ouverte 2 jours après le paiement, close après 30.
        $fresh = $this->orderOf($buyer, [$victor], daysAgo: 2);
        $fresh->update(['paid_at' => now()->subDays(2)->addSecond()]);
        $this->rate($buyer, $fresh, $victor, ['rating' => 5])->assertSessionHasErrors('rating');
        $this->travel(2)->seconds();
        $this->rate($buyer, $fresh, $victor, ['rating' => 5])->assertSessionHasNoErrors();

        $late = $this->orderOf($buyer, [$victor], daysAgo: 31);
        $this->rate($buyer, $late, $victor, ['rating' => 3])->assertSessionHasNoErrors();
        $this->travel(2)->days();
        $this->rate($buyer, $late, $victor, ['rating' => 5])->assertSessionHasErrors('rating');
        $this->assertSame(3, SellerRating::query()->where('order_id', $late->id)->sole()->rating);

        // Une note par vendeur et par commande, même hors du contrôleur.
        $this->expectException(QueryException::class);
        SellerRating::query()->create(['seller_id' => $first->id, 'buyer_id' => $buyer->id, 'order_id' => $order->id, 'rating' => 1]);
    }

    public function test_only_the_buyer_of_a_paid_order_can_rate_a_seller_who_sold_to_him(): void
    {
        $buyer = User::factory()->create();
        $seller = User::factory()->seller()->create();
        $stranger = User::factory()->seller()->create();
        $order = $this->orderOf($buyer, [$seller, null]);

        $this->rate(User::factory()->create(), $order, $seller, ['rating' => 1])->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->put("/profile/orders/{$order->id}/ratings/{$seller->id}", ['rating' => 1])->assertRedirect('/login');
        $this->assertSame(0, SellerRating::query()->count());

        // Commande impayée, vendeur étranger à la commande, stock ggdeals.
        $pending = $this->pendingOrder([[GamesKeys::factory()->reserved()->create(['user_id' => $seller->id]), 10]], $buyer);
        $this->rate($buyer, $pending, $seller, ['rating' => 5])->assertSessionHasErrors('rating');
        $this->rate($buyer, $order, $stranger, ['rating' => 5])->assertNotFound();
        $stockOnly = $this->orderOf($buyer, [null]);
        $props = $this->props($this->actingAs($buyer)->get("/profile/orders/{$stockOnly->id}")->assertOk());
        $this->assertSame([], $props['order']['seller_ratings']);

        // On ne se note pas soi-même.
        $other = User::factory()->seller()->create();
        $own = $this->orderOf($seller, [$seller, $other]);
        $this->rate($seller, $own, $seller, ['rating' => 5])->assertNotFound();
        $this->rate($seller, $own, $other, ['rating' => 4])->assertSessionHasNoErrors();
        $this->assertSame(1, SellerRating::query()->count());

        // Vendeur entièrement remboursé ou anonymisé : plus de note ; remboursement partiel : encore possible.
        $refundedSeller = User::factory()->seller()->create();
        $partialSeller = User::factory()->seller()->create();
        $ghost = User::factory()->seller()->create();
        $mixed = $this->orderOf($buyer, [$refundedSeller, $partialSeller, $partialSeller, $ghost]);
        foreach ([$refundedSeller, $partialSeller] as $refunded) {
            $key = $mixed->gameKeys->firstWhere('user_id', $refunded->id);
            KeyReport::factory()->withStatus(KeyReportStatus::REFUNDED)->create([
                'order_id' => $mixed->id,
                'game_key_id' => $key->id,
                'seller_id' => $key->user_id,
                'buyer_id' => $buyer->id,
            ]);
        }
        $ghost->forceFill(['anonymized_at' => now()])->save();

        $this->rate($buyer, $mixed, $refundedSeller, ['rating' => 5])->assertNotFound();
        $this->rate($buyer, $mixed, $ghost, ['rating' => 5])->assertNotFound();
        $this->rate($buyer, $mixed, $partialSeller, ['rating' => 5])->assertSessionHasNoErrors();

        $ratings = $this->props($this->actingAs($buyer)->get("/profile/orders/{$mixed->id}"))['order']['seller_ratings'];
        $this->assertSame([$partialSeller->id], array_column($ratings, 'seller_id'));
        $this->assertSame(2, SellerRating::query()->count());
    }

    // --- Afficher ----------------------------------------------------------

    public function test_the_game_page_and_the_seller_space_show_the_reputation(): void
    {
        $game = Games::factory()->create();
        [$seller, $newcomer, $other] = User::factory()->seller()->count(3)->create()->all();
        $offer = $this->offerOf($seller, $game);
        $newOffer = $this->offerOf($newcomer, $game);
        $otherOffer = $this->offerOf($other, $game);
        $stock = GamesKeys::factory()->create(['game_id' => $game->id, 'user_id' => null]);
        // 5 + 5 + 4 = 4,67 : arrondi à 4,7. Seules les clés vendues comptent.
        $this->rated($seller, [5, 5, 4]);
        GamesKeys::factory()->sold()->forSeller($seller)->create();
        GamesKeys::factory()->reserved()->forSeller($seller)->create();
        $this->rated($newcomer, [5, 5]);
        $this->rated($other, [1]);

        $this->assertSame(
            ['average' => 4.7, 'ratings_count' => 3, 'sales_count' => 4, 'is_new' => false],
            $this->offerProps($game, $offer)['seller_reputation'],
        );
        $this->assertTrue($this->offerProps($game, $newOffer)['seller_reputation']['is_new']);
        $this->assertSame(1, $this->offerProps($game, $otherOffer)['seller_reputation']['ratings_count']);
        $this->assertNull($this->offerProps($game, $stock)['seller_reputation']);

        $fresh = User::factory()->seller()->create();
        $empty = $this->props($this->actingAs($fresh)->get('/seller/stats')->assertOk())['reputation'];
        $this->assertNull($empty['average']);
        $this->assertTrue($empty['is_new']);

        foreach (range(1, 7) as $day) {
            $buyer = User::factory()->create(['firstname' => 'Alice', 'lastname' => 'Martin']);
            $order = $this->orderOf($buyer, [$fresh]);
            $rating = SellerRating::query()->create([
                'seller_id' => $fresh->id,
                'buyer_id' => $buyer->id,
                'order_id' => $order->id,
                'rating' => $day % 2 === 0 ? 4 : 5,
                'comment' => $day === 7 ? null : "Avis {$day}",
            ]);
            $rating->forceFill(['created_at' => now()->subDays(10 - $day)])->save();
        }

        $reputation = $this->props($this->actingAs($fresh)->get('/seller/stats')->assertOk())['reputation'];
        $this->assertSame(4.6, $reputation['average']);
        $this->assertSame(7, $reputation['ratings_count']);
        $this->assertSame(['Avis 6', 'Avis 5', 'Avis 4', 'Avis 3', 'Avis 2'], array_column($reputation['comments'], 'comment'));
        $this->assertSame('Alice M.', $reputation['comments'][0]['buyer']);
    }

    // --- Anonymisation -----------------------------------------------------

    public function test_ratings_survive_the_anonymization_of_the_buyer_or_of_the_seller(): void
    {
        $seller = User::factory()->seller()->create();
        $buyer = User::factory()->create(['firstname' => 'Jean', 'lastname' => 'Dupont', 'name' => 'Jean Dupont']);
        $order = $this->orderOf($buyer, [$seller]);
        $this->rate($buyer, $order, $seller, ['rating' => 2, 'comment' => 'Décevant'])->assertSessionHasNoErrors();
        $this->rated($seller, [5, 5]);

        $this->actingAs($buyer)->delete('/profile', ['password' => 'password'])->assertSessionHasNoErrors();

        $this->assertNotNull($buyer->fresh()->anonymized_at);
        $reputation = $this->props($this->actingAs($seller)->get('/seller/stats')->assertOk())['reputation'];
        $this->assertSame(3, $reputation['ratings_count']);
        $this->assertSame('Utilisateur supprimé', $reputation['comments'][0]['buyer']);
        $this->assertStringNotContainsString('Dupont', json_encode($reputation));

        $leaving = User::factory()->seller()->create(['name' => 'Marc Vendeur']);
        $client = User::factory()->create();
        $leavingOrder = $this->orderOf($client, [$leaving]);
        $this->rate($client, $leavingOrder, $leaving, ['rating' => 4, 'comment' => 'Sérieux'])->assertSessionHasNoErrors();
        $this->rated($leaving, [5, 3]);

        $this->actingAs($leaving)->delete('/profile', ['password' => 'password'])->assertSessionHasNoErrors();

        $this->assertNotNull($leaving->fresh()->anonymized_at);
        $this->assertSame(3, app(SellerReputation::class)->forSellers([$leaving->id])[$leaving->id]['ratings_count']);
        $props = $this->props($this->actingAs($client)->get("/profile/orders/{$leavingOrder->id}")->assertOk());
        $this->assertSame([], $props['order']['seller_ratings']);
    }
}
