<?php

namespace App\Policies;

use App\Models\Order;
use App\Models\User;

class OrderPolicy
{
    public function view(User $user, Order $order): bool
    {
        return $order->user_id === $user->id;
    }

    public function rate(User $user, Order $order): bool
    {
        return $order->user_id === $user->id;
    }

    /**
     * Signaler une clé : seul l'acheteur de la commande, jamais le vendeur ni un admin.
     */
    public function report(User $user, Order $order): bool
    {
        return $order->user_id === $user->id;
    }

    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }
}
