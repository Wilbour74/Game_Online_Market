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
use Illuminate\Support\Facades\DB;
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

    // --- Noter -------------------------------------------------------------

    public function test_the_buyer_rates_a_seller_with_an_optional_comment(): void
    {
        $buyer = User::factory()->create();
        $seller = User::factory()->seller()->create();
        $order = $this->orderOf($buyer, [$seller]);

        $this->rate($buyer, $order, $seller, ['rating' => 4, 'comment' => 'Clé reçue vite.'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $rating = SellerRating::query()->sole();
        $this->assertSame([$seller->id, $buyer->id, $order->id, 4, 'Clé reçue vite.'], [
            $rating->seller_id, $rating->buyer_id, $rating->order_id, $rating->rating, $rating->comment,
        ]);

        $other = $this->orderOf($buyer, [$seller]);
        $this->rate($buyer, $other, $seller, ['rating' => 5, 'comment' => ''])->assertSessionHasNoErrors();
        $this->assertNull(SellerRating::query()->where('order_id', $other->id)->sole()->comment);
    }

    public function test_each_seller_of_an_order_is_rated_once_and_a_second_submit_edits_the_note(): void
    {
        $buyer = User::factory()->create();
        [$first, $second] = User::factory()->seller()->count(2)->create()->all();
        $order = $this->orderOf($buyer, [$first, $second, $first]);

        $this->rate($buyer, $order, $first, ['rating' => 2, 'comment' => 'Moyen'])->assertSessionHasNoErrors();
        $this->rate($buyer, $order, $first, ['rating' => 5, 'comment' => null])->assertSessionHasNoErrors();
        $this->rate($buyer, $order, $second, ['rating' => 3])->assertSessionHasNoErrors();

        $this->assertSame(2, SellerRating::query()->count());
        $edited = SellerRating::query()->where('seller_id', $first->id)->sole();
        $this->assertSame(5, $edited->rating);
        $this->assertNull($edited->comment);
    }

    public function test_the_table_refuses_a_second_rating_for_the_same_order_and_seller(): void
    {
        $buyer = User::factory()->create();
        $seller = User::factory()->seller()->create();
        $order = $this->orderOf($buyer, [$seller]);
        $row = ['seller_id' => $seller->id, 'buyer_id' => $buyer->id, 'order_id' => $order->id, 'rating' => 4];

        SellerRating::query()->create($row);

        $this->expectException(QueryException::class);
        SellerRating::query()->create([...$row, 'rating' => 1]);
    }

    public function test_the_rating_opens_two_days_after_payment(): void
    {
        $buyer = User::factory()->create();
        $seller = User::factory()->seller()->create();
        $order = $this->orderOf($buyer, [$seller], daysAgo: 2);
        // Payée il y a 2 jours, moins une seconde : encore fermée.
        $order->update(['paid_at' => now()->subDays(2)->addSecond()]);

        $this->rate($buyer, $order, $seller, ['rating' => 5])
            ->assertSessionHasErrors(['rating' => 'Tu pourras noter ce vendeur à partir du 28 novembre 2026, le temps d’activer ta clé.']);
        $this->assertSame(0, SellerRating::query()->count());

        $this->travel(2)->seconds();

        $this->rate($buyer, $order, $seller, ['rating' => 5])->assertSessionHasNoErrors();
        $this->assertSame(1, SellerRating::query()->count());
    }

    public function test_the_rating_stays_editable_for_thirty_days_then_closes(): void
    {
        $buyer = User::factory()->create();
        $seller = User::factory()->seller()->create();
        // Ouverte depuis 29 jours : il reste un jour.
        $order = $this->orderOf($buyer, [$seller], daysAgo: 31);

        $this->rate($buyer, $order, $seller, ['rating' => 3])->assertSessionHasNoErrors();

        $this->travel(2)->days();

        $this->rate($buyer, $order, $seller, ['rating' => 5])
            ->assertSessionHasErrors(['rating' => 'La période de notation s’est terminée le 29 novembre 2026.']);
        $this->assertSame(3, SellerRating::query()->sole()->rating);
    }

    public function test_an_unpaid_order_cannot_be_rated(): void
    {
        $buyer = User::factory()->create();
        $seller = User::factory()->seller()->create();
        $order = $this->pendingOrder([[GamesKeys::factory()->reserved()->create(['user_id' => $seller->id]), 10]], $buyer);

        $this->rate($buyer, $order, $seller, ['rating' => 5])
            ->assertSessionHasErrors(['rating' => 'Tu pourras noter le vendeur une fois la commande payée.']);
        $this->assertSame(0, SellerRating::query()->count());
    }

    public function test_the_ggdeals_stock_and_foreign_sellers_cannot_be_rated(): void
    {
        $buyer = User::factory()->create();
        $seller = User::factory()->seller()->create();
        $stranger = User::factory()->seller()->create();
        $order = $this->orderOf($buyer, [$seller, null]);

        $this->rate($buyer, $order, $stranger, ['rating' => 5])->assertNotFound();
        $this->assertSame(0, SellerRating::query()->count());

        $stockOnly = $this->orderOf($buyer, [null]);
        $props = $this->props($this->actingAs($buyer)->get("/profile/orders/{$stockOnly->id}")->assertOk());
        $this->assertSame([], $props['order']['seller_ratings']);
    }

    public function test_a_seller_cannot_rate_himself_on_his_own_order(): void
    {
        $seller = User::factory()->seller()->create();
        $other = User::factory()->seller()->create();
        $order = $this->orderOf($seller, [$seller, $other]);

        $this->rate($seller, $order, $seller, ['rating' => 5])->assertNotFound();
        $this->assertSame(0, SellerRating::query()->count());

        $props = $this->props($this->actingAs($seller)->get("/profile/orders/{$order->id}")->assertOk());
        $this->assertSame([$other->id], array_column($props['order']['seller_ratings'], 'seller_id'));

        $this->rate($seller, $order, $other, ['rating' => 4])->assertSessionHasNoErrors();
        $this->assertSame(1, SellerRating::query()->count());
    }

    public function test_sending_the_same_rating_twice_does_not_create_a_duplicate(): void
    {
        $buyer = User::factory()->create();
        $seller = User::factory()->seller()->create();
        $order = $this->orderOf($buyer, [$seller]);

        $this->rate($buyer, $order, $seller, ['rating' => 4, 'comment' => 'Top'])->assertSessionHasNoErrors();
        $this->rate($buyer, $order, $seller, ['rating' => 4, 'comment' => 'Top'])->assertSessionHasNoErrors();

        $rating = SellerRating::query()->sole();
        $this->assertSame([4, 'Top'], [$rating->rating, $rating->comment]);
    }

    public function test_a_rating_is_impossible_on_an_order_that_is_not_the_buyers(): void
    {
        $buyer = User::factory()->create();
        $intruder = User::factory()->create();
        $seller = User::factory()->seller()->create();
        $order = $this->orderOf($buyer, [$seller]);

        $this->rate($intruder, $order, $seller, ['rating' => 1])->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->put("/profile/orders/{$order->id}/ratings/{$seller->id}", ['rating' => 1])->assertRedirect('/login');
        $this->assertSame(0, SellerRating::query()->count());
    }

    public function test_a_seller_whose_keys_were_all_refunded_or_who_is_anonymized_cannot_be_rated(): void
    {
        $buyer = User::factory()->create();
        $refundedSeller = User::factory()->seller()->create();
        $partialSeller = User::factory()->seller()->create();
        $ghost = User::factory()->seller()->create();
        $order = $this->orderOf($buyer, [$refundedSeller, $partialSeller, $partialSeller, $ghost]);

        $refundedKey = $order->gameKeys->firstWhere('user_id', $refundedSeller->id);
        $partialKey = $order->gameKeys->firstWhere('user_id', $partialSeller->id);
        foreach ([$refundedKey, $partialKey] as $key) {
            KeyReport::factory()->withStatus(KeyReportStatus::REFUNDED)->create([
                'order_id' => $order->id,
                'game_key_id' => $key->id,
                'seller_id' => $key->user_id,
                'buyer_id' => $buyer->id,
            ]);
        }
        $ghost->forceFill(['anonymized_at' => now()])->save();

        $this->rate($buyer, $order, $refundedSeller, ['rating' => 5])->assertNotFound();
        $this->rate($buyer, $order, $ghost, ['rating' => 5])->assertNotFound();
        $this->rate($buyer, $order, $partialSeller, ['rating' => 5])->assertSessionHasNoErrors();

        $ratings = $this->props($this->actingAs($buyer)->get("/profile/orders/{$order->id}"))['order']['seller_ratings'];
        $this->assertSame([$partialSeller->id], array_column($ratings, 'seller_id'));
        $this->assertSame(1, SellerRating::query()->count());
    }

    public function test_the_note_and_the_comment_are_validated(): void
    {
        $buyer = User::factory()->create();
        $seller = User::factory()->seller()->create();
        $order = $this->orderOf($buyer, [$seller]);

        foreach ([[], ['rating' => 0], ['rating' => 6], ['rating' => 'abc'], ['rating' => 3.5]] as $data) {
            $this->rate($buyer, $order, $seller, $data)->assertSessionHasErrors('rating');
        }
        $this->rate($buyer, $order, $seller, ['rating' => 3, 'comment' => str_repeat('a', 501)])->assertSessionHasErrors('comment');
        $this->assertSame(0, SellerRating::query()->count());

        $this->rate($buyer, $order, $seller, ['rating' => 3, 'comment' => str_repeat('a', 500)])->assertSessionHasNoErrors();
        $this->assertSame(500, mb_strlen(SellerRating::query()->sole()->comment));
    }

    public function test_the_order_page_tells_each_seller_whether_the_rating_is_locked_open_or_closed(): void
    {
        $buyer = User::factory()->create();
        $seller = User::factory()->seller()->create(['name' => 'Victor Vendeur']);
        $seller->sellerProfile->update(['pseudo' => 'VictorKeys']);
        $ratingState = fn (Order $order): array => $this->props($this->actingAs($buyer)->get("/profile/orders/{$order->id}")->assertOk())['order']['seller_ratings'][0];

        $locked = $ratingState($this->orderOf($buyer, [$seller], daysAgo: 1));
        $open = $ratingState($this->orderOf($buyer, [$seller], daysAgo: 10));
        $closed = $ratingState($this->orderOf($buyer, [$seller], daysAgo: 40));

        $this->assertSame(['locked', 'open', 'closed'], [$locked['state'], $open['state'], $closed['state']]);
        $this->assertSame($seller->id, $open['seller_id']);
        // Le pseudo public, jamais le nom du compte.
        $this->assertSame('VictorKeys', $open['seller_name']);
        $this->assertNull($open['rating']);

        $this->rate($buyer, Order::query()->latest('id')->skip(1)->firstOrFail(), $seller, ['rating' => 4, 'comment' => 'Bien']);
        $this->assertSame([4, 'Bien'], [
            $ratingState(Order::query()->latest('id')->skip(1)->firstOrFail())['rating'],
            $ratingState(Order::query()->latest('id')->skip(1)->firstOrFail())['comment'],
        ]);
    }

    // --- Afficher ----------------------------------------------------------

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

    public function test_the_game_page_shows_the_average_and_the_sold_keys_of_each_seller(): void
    {
        $game = Games::factory()->create();
        $seller = User::factory()->seller()->create();
        $offer = $this->offerOf($seller, $game);
        // 5 + 5 + 4 = 4,67 : arrondi à 4,7. Seules les clés vendues comptent.
        $this->rated($seller, [5, 5, 4]);
        GamesKeys::factory()->sold()->forSeller($seller)->create();
        GamesKeys::factory()->reserved()->forSeller($seller)->create();

        $reputation = $this->offerProps($game, $offer)['seller_reputation'];

        $this->assertSame(['average' => 4.7, 'ratings_count' => 3, 'sales_count' => 4, 'is_new' => false], $reputation);
    }

    public function test_a_seller_with_fewer_than_three_ratings_is_a_new_seller_with_his_sales(): void
    {
        $game = Games::factory()->create();
        $seller = User::factory()->seller()->create();
        $offer = $this->offerOf($seller, $game);
        $this->rated($seller, [5, 5]);

        $reputation = $this->offerProps($game, $offer)['seller_reputation'];

        $this->assertTrue($reputation['is_new']);
        $this->assertSame(2, $reputation['sales_count']);

        $this->rated($seller, [1]);
        $this->assertFalse($this->offerProps($game, $offer)['seller_reputation']['is_new']);
    }

    public function test_a_seller_without_any_rating_has_no_average_and_the_stock_has_no_reputation(): void
    {
        $game = Games::factory()->create();
        $seller = User::factory()->seller()->create();
        $offer = $this->offerOf($seller, $game);
        $stock = GamesKeys::factory()->create(['game_id' => $game->id, 'user_id' => null]);

        $this->assertSame(
            ['average' => null, 'ratings_count' => 0, 'sales_count' => 0, 'is_new' => true],
            $this->offerProps($game, $offer)['seller_reputation'],
        );
        $this->assertNull($this->offerProps($game, $stock)['seller_reputation']);
    }

    public function test_ratings_are_counted_for_the_rated_seller_only(): void
    {
        $game = Games::factory()->create();
        [$rated, $other] = User::factory()->seller()->count(2)->create()->all();
        $ratedOffer = $this->offerOf($rated, $game);
        $otherOffer = $this->offerOf($other, $game);
        $this->rated($rated, [5, 5, 5]);
        $this->rated($other, [1]);

        $this->assertSame(5.0, $this->offerProps($game, $ratedOffer)['seller_reputation']['average']);
        $this->assertSame(1, $this->offerProps($game, $otherOffer)['seller_reputation']['ratings_count']);
    }

    // --- Performance -------------------------------------------------------

    /**
     * @return list<string> requêtes SQL exécutées par la fiche
     */
    private function queriesOfGamePage(Games $game): array
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get("/games/{$game->id}")->assertOk();
        $queries = array_column(DB::getQueryLog(), 'query');
        DB::disableQueryLog();

        return $queries;
    }

    public function test_the_ratings_and_sales_of_all_offers_are_computed_in_one_query(): void
    {
        $game = Games::factory()->create();
        $sellers = User::factory()->seller()->count(8)->create();
        foreach ($sellers as $seller) {
            $this->offerOf($seller, $game);
            $this->rated($seller, [4, 5, 3]);
        }

        $queries = $this->queriesOfGamePage($game);
        $ratingQueries = array_filter($queries, fn (string $sql): bool => str_contains($sql, 'seller_ratings'));

        $this->assertCount(1, $ratingQueries);
        // Les ventes sont dans la même requête que les notes.
        $this->assertStringContainsString('sales_count', reset($ratingQueries));
        $this->assertStringContainsString('ratings_count', reset($ratingQueries));
    }

    public function test_the_number_of_queries_of_the_game_page_does_not_grow_with_the_sellers(): void
    {
        $game = Games::factory()->create();
        $first = User::factory()->seller()->create();
        $this->offerOf($first, $game);
        $this->rated($first, [5, 5, 5]);
        $one = count($this->queriesOfGamePage($game));

        foreach (User::factory()->seller()->count(6)->create() as $seller) {
            $this->offerOf($seller, $game);
            $this->rated($seller, [4, 4, 4]);
        }

        $this->assertSame($one, count($this->queriesOfGamePage($game)));
    }

    // --- Espace vendeur ----------------------------------------------------

    public function test_the_seller_space_shows_the_average_and_the_latest_comments(): void
    {
        $seller = User::factory()->seller()->create();
        $other = User::factory()->seller()->create();
        $this->rated($other, [1]);

        foreach (range(1, 7) as $day) {
            $buyer = User::factory()->create(['firstname' => 'Alice', 'lastname' => 'Martin']);
            $order = $this->orderOf($buyer, [$seller]);
            $rating = SellerRating::query()->create([
                'seller_id' => $seller->id,
                'buyer_id' => $buyer->id,
                'order_id' => $order->id,
                'rating' => $day % 2 === 0 ? 4 : 5,
                'comment' => $day === 7 ? null : "Avis {$day}",
            ]);
            $rating->forceFill(['created_at' => now()->subDays(10 - $day)])->save();
        }

        $reputation = $this->props($this->actingAs($seller)->get('/seller/stats')->assertOk())['reputation'];

        // 4 fois 5 et 3 fois 4 : 32 / 7 = 4,57.
        $this->assertSame(4.6, $reputation['average']);
        $this->assertSame(7, $reputation['ratings_count']);
        $this->assertSame(7, $reputation['sales_count']);
        $this->assertFalse($reputation['is_new']);
        $this->assertSame(['Avis 6', 'Avis 5', 'Avis 4', 'Avis 3', 'Avis 2'], array_column($reputation['comments'], 'comment'));
        $this->assertSame('Alice M.', $reputation['comments'][0]['buyer']);
        $this->assertSame(4, $reputation['comments'][0]['rating']);
    }

    public function test_a_seller_without_rating_gets_an_empty_reputation(): void
    {
        $seller = User::factory()->seller()->create();

        $reputation = $this->props($this->actingAs($seller)->get('/seller/stats')->assertOk())['reputation'];

        $this->assertNull($reputation['average']);
        $this->assertSame(0, $reputation['ratings_count']);
        $this->assertTrue($reputation['is_new']);
        $this->assertSame([], $reputation['comments']);
    }

    // --- Anonymisation -----------------------------------------------------

    public function test_an_anonymized_buyer_keeps_his_rating_signed_as_a_deleted_user(): void
    {
        $seller = User::factory()->seller()->create();
        $buyer = User::factory()->create(['firstname' => 'Jean', 'lastname' => 'Dupont', 'name' => 'Jean Dupont']);
        $order = $this->orderOf($buyer, [$seller]);
        $this->rate($buyer, $order, $seller, ['rating' => 2, 'comment' => 'Décevant'])->assertSessionHasNoErrors();
        $this->rated($seller, [5, 5]);

        $this->actingAs($buyer)->delete('/profile', ['password' => 'password'])->assertSessionHasNoErrors();

        $this->assertNotNull($buyer->fresh()->anonymized_at);
        $this->assertSame(1, SellerRating::query()->where('buyer_id', $buyer->id)->count());

        $reputation = $this->props($this->actingAs($seller)->get('/seller/stats')->assertOk())['reputation'];
        $this->assertSame(3, $reputation['ratings_count']);
        $this->assertSame(4.0, $reputation['average']);
        $this->assertSame('Utilisateur supprimé', $reputation['comments'][0]['buyer']);
        $this->assertSame('Décevant', $reputation['comments'][0]['comment']);
        $this->assertStringNotContainsString('Dupont', json_encode($reputation));
    }

    public function test_an_anonymized_seller_keeps_the_received_ratings_and_the_pages_still_work(): void
    {
        $seller = User::factory()->seller()->create(['name' => 'Marc Vendeur']);
        $buyer = User::factory()->create();
        $order = $this->orderOf($buyer, [$seller]);
        $this->rate($buyer, $order, $seller, ['rating' => 4, 'comment' => 'Sérieux'])->assertSessionHasNoErrors();
        $this->rated($seller, [5, 3]);

        $this->actingAs($seller)->delete('/profile', ['password' => 'password'])->assertSessionHasNoErrors();

        $this->assertNotNull($seller->fresh()->anonymized_at);
        $this->assertSame(3, SellerRating::query()->where('seller_id', $seller->id)->count());

        $reputation = app(SellerReputation::class)->forSellers([$seller->id])[$seller->id];
        $this->assertSame(3, $reputation['ratings_count']);
        $this->assertSame(4.0, $reputation['average']);

        $props = $this->props($this->actingAs($buyer)->get("/profile/orders/{$order->id}")->assertOk());
        // Un vendeur anonymisé ne se note plus : son bloc n'est plus proposé.
        $this->assertSame([], $props['order']['seller_ratings']);
    }
}
