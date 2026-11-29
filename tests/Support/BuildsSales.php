<?php

namespace Tests\Support;

use App\Models\GamesKeys;
use App\Models\Order;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

trait BuildsSales
{
    /**
     * Crée une commande payée. Chaque ligne est [clé, prix payé].
     *
     * @param  list<array{0: GamesKeys, 1: float}>  $lines
     */
    protected function paidOrder(array $lines, ?CarbonInterface $paidAt = null, ?User $buyer = null): Order
    {
        $paidAt ??= now();

        return $this->attachLines(
            Order::factory()->paid($paidAt)->create([
                'user_id' => ($buyer ?? User::factory()->create())->id,
                'created_at' => $paidAt,
                'updated_at' => $paidAt,
            ]),
            $lines,
        );
    }

    /**
     * @param  list<array{0: GamesKeys, 1: float}>  $lines
     */
    protected function pendingOrder(array $lines, ?User $buyer = null): Order
    {
        return $this->attachLines(
            Order::factory()->create(['user_id' => ($buyer ?? User::factory()->create())->id]),
            $lines,
        );
    }

    /**
     * @param  list<array{0: GamesKeys, 1: float}>  $lines
     */
    private function attachLines(Order $order, array $lines): Order
    {
        foreach ($lines as [$key, $price]) {
            $order->gameKeys()->attach($key->id, ['unit_price' => $price]);
        }

        $order->update(['total_price' => array_sum(array_column($lines, 1))]);

        return $order;
    }

    /**
     * @return array<string, mixed>
     */
    protected function props(TestResponse $response): array
    {
        return $response->viewData('page')['props'];
    }

    /**
     * Vérifie au passage que le fichier .vue de la page existe.
     */
    protected function pageName(TestResponse $response): string
    {
        $name = $response->viewData('page')['component'];

        $response->assertInertia(fn (Assert $page) => $page->component($name));

        return $name;
    }

    /**
     * Aucune donnée de page ne doit contenir un code de clé ni son empreinte.
     */
    protected function assertNoKeyCodeIn(TestResponse $response, GamesKeys ...$keys): void
    {
        $page = json_encode($response->viewData('page'));

        $this->assertStringNotContainsString('"code"', $page);
        $this->assertStringNotContainsString('code_hash', $page);

        foreach ($keys as $key) {
            $this->assertStringNotContainsString($key->code, $response->getContent());
            $this->assertStringNotContainsString($key->code_hash, $response->getContent());
        }
    }
}
