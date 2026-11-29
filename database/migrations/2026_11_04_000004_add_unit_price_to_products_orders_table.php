<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products_orders', function (Blueprint $table) {
            $table->decimal('unit_price', 10, 2)->nullable();
        });

        // Prix payé : prix affiché moins la promotion, arrondi au centime comme
        // dans le seeder de démo.
        DB::table('products_orders')->update([
            'unit_price' => DB::raw('COALESCE((SELECT ROUND(game_key.price * (100 - COALESCE(game_key.promotion, 0)) / 100, 2) FROM game_key WHERE game_key.id = products_orders.game_key_id), 0)'),
        ]);

        $this->splitOrderTotalsOnUnpricedLines();

        Schema::table('products_orders', function (Blueprint $table) {
            $table->decimal('unit_price', 10, 2)->nullable(false)->change();

            // Une clé vendue ne disparaît plus d'une commande.
            $table->dropForeign(['game_key_id']);
            $table->foreign('game_key_id')->references('id')->on('game_key')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('products_orders', function (Blueprint $table) {
            $table->dropForeign(['game_key_id']);
            $table->foreign('game_key_id')->references('id')->on('game_key')->cascadeOnDelete();
            $table->dropColumn('unit_price');
        });
    }

    /**
     * game_key.price est nullable. Une ligne sans prix reçoit sa part de ce que le
     * total de la commande ne couvre pas, pour ne pas sous-estimer les ventes.
     */
    private function splitOrderTotalsOnUnpricedLines(): void
    {
        $orderIds = DB::table('products_orders')
            ->join('game_key', 'game_key.id', '=', 'products_orders.game_key_id')
            ->whereNull('game_key.price')
            ->distinct()
            ->pluck('products_orders.order_id');

        foreach ($orderIds as $orderId) {
            $lines = DB::table('products_orders')
                ->join('game_key', 'game_key.id', '=', 'products_orders.game_key_id')
                ->where('products_orders.order_id', $orderId)
                ->orderBy('products_orders.id')
                ->get(['products_orders.id', 'products_orders.unit_price', 'game_key.price']);

            $unpriced = $lines->whereNull('price')->values();
            $totalCents = (int) round(DB::table('orders')->where('id', $orderId)->value('total_price') * 100);
            $pricedCents = $lines->whereNotNull('price')->sum(fn (object $line): int => (int) round($line->unit_price * 100));
            $remainingCents = max(0, $totalCents - $pricedCents);

            $share = intdiv($remainingCents, $unpriced->count());
            $extraCents = $remainingCents % $unpriced->count();

            foreach ($unpriced as $index => $line) {
                $cents = $share + ($index < $extraCents ? 1 : 0);

                DB::table('products_orders')->where('id', $line->id)->update(['unit_price' => $cents / 100]);
            }
        }
    }
};
