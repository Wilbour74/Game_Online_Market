<?php

namespace App\Notifications;

use App\Models\Order;
use App\Models\User;
use App\Notifications\Channels\OrderDatabaseChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Une notification par commande et par vendeur, qui regroupe ses clés vendues.
 * Elle ne porte que des données publiques : jeu, launcher, prix. Jamais le code
 * d'une clé ni une donnée de l'acheteur.
 */
class SaleNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  list<array{game: string, launcher: string|null, price: float}>  $lines
     */
    public function __construct(
        public readonly int $orderId,
        public readonly array $lines,
    ) {}

    /**
     * Lignes de la commande qui appartiennent au vendeur, ou null s'il n'en a aucune.
     */
    public static function forSeller(Order $order, User $seller): ?self
    {
        $lines = $order->gameKeys()
            ->where('game_key.user_id', $seller->id)
            ->with('game:id,name')
            ->orderBy('game_key.id')
            ->get(['game_key.id', 'game_key.game_id', 'game_key.user_id', 'game_key.launcher'])
            ->map(fn ($key): array => [
                'game' => (string) $key->game?->name,
                'launcher' => $key->launcher?->label(),
                'price' => round((float) $key->pivot->unit_price, 2),
            ])
            ->all();

        return $lines === [] ? null : new self($order->id, $lines);
    }

    /**
     * Dans l'application tout de suite, par e-mail via la file d'attente.
     *
     * @return array<string, string>
     */
    public function viaConnections(): array
    {
        return [OrderDatabaseChannel::class => 'sync'];
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return [
            OrderDatabaseChannel::class,
            ...(($notifiable->sale_emails_enabled ?? true) ? ['mail'] : []),
        ];
    }

    public function earnings(): float
    {
        return round(array_sum(array_column($this->lines, 'price')), 2);
    }

    /**
     * @return array<string, mixed>
     */
    public function toDatabase(object $notifiable): array
    {
        return [
            'order_id' => $this->orderId,
            'count' => count($this->lines),
            'earnings' => $this->earnings(),
            'lines' => $this->lines,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $count = count($this->lines);
        $message = (new MailMessage)
            ->subject($count === 1 ? 'Tu as vendu une clé sur ggdeals' : "Tu as vendu {$count} clés sur ggdeals")
            ->greeting('Bonne nouvelle !')
            ->line($count === 1
                ? "Une de tes clés vient d'être vendue :"
                : "{$count} de tes clés viennent d'être vendues dans la même commande :");

        foreach ($this->lines as $line) {
            $launcher = $line['launcher'] === null ? '' : " ({$line['launcher']})";
            $message->line("- {$line['game']}{$launcher} : ".self::money($line['price']));
        }

        return $message
            ->line('Gains de cette vente : '.self::money($this->earnings()))
            ->action('Voir mes statistiques', route('seller.stats'))
            ->line('Tu peux couper ces e-mails depuis ton profil. Les notifications restent dans ton espace vendeur.');
    }

    private static function money(float $amount): string
    {
        return number_format($amount, 2, ',', ' ').' €';
    }
}
