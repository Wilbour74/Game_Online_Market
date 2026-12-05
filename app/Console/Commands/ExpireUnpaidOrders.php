<?php

namespace App\Console\Commands;

use App\Enums\GameKeyStatus;
use App\Enums\StatusEnum;
use App\Models\GamesKeys;
use App\Models\Order;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

#[Signature('orders:expire')]
#[Description('Libère les clés réservées par les commandes dont le délai de paiement a expiré')]
class ExpireUnpaidOrders extends Command
{
    public function handle(): int
    {
        $orderIds = Order::query()
            ->where('status', StatusEnum::AWAITING_PAYMENT)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->orderBy('id')
            ->pluck('id');

        $expired = 0;

        foreach ($orderIds as $orderId) {
            $expired += $this->expire((int) $orderId) ? 1 : 0;
        }

        $this->info("{$expired} commande(s) expirée(s).");

        return self::SUCCESS;
    }

    private function expire(int $orderId): bool
    {
        return DB::transaction(function () use ($orderId): bool {
            $order = Order::query()->lockForUpdate()->find($orderId);

            if ($order === null
                || $order->status !== StatusEnum::AWAITING_PAYMENT
                || $order->expires_at === null
                || $order->expires_at->isFuture()) {
                return false;
            }

            $keyIds = $order->gameKeys()->pluck('game_key.id');
            $keys = GamesKeys::query()
                ->whereIn('id', $keyIds)
                ->where('status', GameKeyStatus::RESERVED)
                ->lockForUpdate()
                ->get();

            foreach ($keys as $key) {
                $hasAnotherActiveOrder = DB::table('products_orders')
                    ->join('orders', 'orders.id', '=', 'products_orders.order_id')
                    ->where('products_orders.game_key_id', $key->id)
                    ->where('orders.id', '!=', $order->id)
                    ->whereIn('orders.status', [
                        StatusEnum::AWAITING_PAYMENT->value,
                        StatusEnum::PAID->value,
                    ])
                    ->exists();

                if (! $hasAnotherActiveOrder) {
                    $key->status = GameKeyStatus::AVAILABLE;
                    $key->save();
                }
            }

            $order->status = StatusEnum::EXPIRED;
            $order->save();

            return true;
        });
    }
}
