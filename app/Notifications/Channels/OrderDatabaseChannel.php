<?php

namespace App\Notifications\Channels;

use Illuminate\Notifications\Channels\DatabaseChannel;
use Illuminate\Notifications\Notification;

/**
 * Canal `database` qui range aussi la commande dans sa propre colonne : la base
 * refuse alors un doublon (voir l'index unique de `notifications`).
 */
class OrderDatabaseChannel extends DatabaseChannel
{
    /**
     * @return array<string, mixed>
     */
    protected function buildPayload($notifiable, Notification $notification)
    {
        return [
            ...parent::buildPayload($notifiable, $notification),
            'order_id' => $notification->orderId,
        ];
    }
}
