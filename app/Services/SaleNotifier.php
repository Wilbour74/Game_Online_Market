<?php

namespace App\Services;

use App\Models\Order;
use App\Models\User;
use App\Notifications\SaleNotification;
use Throwable;

class SaleNotifier
{
    /**
     * Prévient chaque vendeur concerné, une seule fois par commande. Les clés
     * du stock ggdeals n'ont pas de vendeur : elles ne notifient personne.
     */
    public function notifyOrder(Order $order): void
    {
        $sellers = User::query()
            ->notAnonymized()
            ->whereIn('id', $order->gameKeys()->whereNotNull('game_key.user_id')->select('game_key.user_id'))
            ->get();

        foreach ($sellers as $seller) {
            $alreadySent = $seller->notifications()
                ->where('type', SaleNotification::class)
                ->where('order_id', $order->id)
                ->exists();

            if ($alreadySent) {
                continue;
            }

            $notification = SaleNotification::forSeller($order, $seller);

            if ($notification === null) {
                continue;
            }

            // Un envoi qui échoue ne doit pas priver les autres vendeurs.
            try {
                $seller->notify($notification);
            } catch (Throwable $exception) {
                report($exception);
            }
        }
    }
}
