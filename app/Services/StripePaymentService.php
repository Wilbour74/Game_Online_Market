<?php

namespace App\Services;

use App\Models\PaymentCheckout;
use App\Models\User;
use Stripe\StripeClient;
use Stripe\Webhook;

class StripePaymentService
{
    /**
     * @return array{id: string, url: string}
     */
    public function createCheckout(PaymentCheckout $checkout, User $user): array
    {
        $session = $this->client()->checkout->sessions->create([
            'mode' => 'payment',
            'customer_email' => $user->email,
            'client_reference_id' => (string) $checkout->id,
            'metadata' => ['checkout_id' => (string) $checkout->id],
            'line_items' => $checkout->items->map(fn ($item): array => [
                'quantity' => 1,
                'price_data' => [
                    'currency' => config('services.stripe.currency', 'eur'),
                    'unit_amount' => (int) round((float) $item->unit_price * 100),
                    'product_data' => [
                        'name' => $item->gameKey->game->name,
                    ],
                ],
            ])->all(),
            'success_url' => route('cart.payment.success').'?session_id={CHECKOUT_SESSION_ID}',
            'cancel_url' => route('cart.payment.cancel').'?session_id={CHECKOUT_SESSION_ID}',
            'expires_at' => now()->addMinutes(31)->timestamp,
        ]);

        return ['id' => $session->id, 'url' => $session->url];
    }

    /**
     * @return array{id: string, status: ?string, payment_status: ?string, payment_intent: ?string, amount_total: ?int, currency: ?string}
     */
    public function retrieveCheckout(string $sessionId): array
    {
        $session = $this->client()->checkout->sessions->retrieve($sessionId);

        return [
            'id' => $session->id,
            'status' => $session->status,
            'payment_status' => $session->payment_status,
            'payment_intent' => is_string($session->payment_intent) ? $session->payment_intent : null,
            'amount_total' => $session->amount_total,
            'currency' => $session->currency,
        ];
    }

    /**
     * @return array{id: string, status: ?string, payment_status: ?string, payment_intent: ?string, amount_total: ?int, currency: ?string}
     */
    public function expireCheckout(string $sessionId): array
    {
        $session = $this->client()->checkout->sessions->expire($sessionId);

        return [
            'id' => $session->id,
            'status' => $session->status,
            'payment_status' => $session->payment_status,
            'payment_intent' => is_string($session->payment_intent) ? $session->payment_intent : null,
            'amount_total' => $session->amount_total,
            'currency' => $session->currency,
        ];
    }

    /**
     * @return array{type: string, session: array<string, mixed>}
     */
    public function verifyWebhook(string $payload, string $signature): array
    {
        $secret = (string) config('services.stripe.webhook_secret');
        if ($secret === '') {
            throw new \LogicException('La signature webhook Stripe n’est pas configurée.');
        }

        $event = Webhook::constructEvent($payload, $signature, $secret);
        $session = $event->data->object;

        return [
            'type' => $event->type,
            'session' => [
                'id' => $session->id ?? '',
                'payment_status' => $session->payment_status ?? null,
                'payment_intent' => is_string($session->payment_intent ?? null)
                    ? $session->payment_intent
                    : null,
                'checkout_id' => $session->metadata->checkout_id ?? null,
                'amount_total' => $session->amount_total ?? null,
                'currency' => $session->currency ?? null,
            ],
        ];
    }

    /**
     * Remboursement partiel d'un paiement. La clé d'idempotence fait que deux
     * appels pour le même litige donnent le même remboursement chez Stripe.
     *
     * @return string identifiant du remboursement (`re_...`)
     */
    public function refund(string $paymentIntentId, int $amountCents, string $idempotencyKey): string
    {
        $refund = $this->client()->refunds->create([
            'payment_intent' => $paymentIntentId,
            'amount' => $amountCents,
            'reason' => 'requested_by_customer',
        ], ['idempotency_key' => $idempotencyKey]);

        return $refund->id;
    }

    public function isConfigured(): bool
    {
        return (string) config('services.stripe.secret') !== '';
    }

    private function client(): StripeClient
    {
        $secret = (string) config('services.stripe.secret');
        if ($secret === '') {
            throw new \LogicException('Le paiement Stripe n’est pas configuré.');
        }

        return new StripeClient($secret);
    }
}
