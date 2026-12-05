<?php

namespace App\Services;

use App\Enums\GameKeyStatus;
use App\Enums\StatusEnum;
use App\Models\Cart;
use App\Models\GamesKeys;
use App\Models\Order;
use App\Models\PaymentCheckout;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Throwable;

class PaymentCheckoutService
{
    public function reserveCart(Cart $cart, User $user, string $waiverVersion): ?PaymentCheckout
    {
        return DB::transaction(function () use ($cart, $user, $waiverVersion): ?PaymentCheckout {
            $lockedCart = Cart::query()->lockForUpdate()->findOrFail($cart->id);
            $offerIds = $lockedCart->items()
                ->orderBy('game_key_id')
                ->lockForUpdate()
                ->pluck('game_key_id');

            if ($offerIds->isEmpty()) {
                return null;
            }

            $keys = GamesKeys::query()
                ->onSale()
                ->whereIn('id', $offerIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get(['id', 'game_id', 'price', 'promotion']);

            if ($keys->count() !== $offerIds->count()) {
                return null;
            }

            $unitPrices = [];
            $totalCents = 0;

            foreach ($keys as $key) {
                $unitPrice = round(
                    (float) $key->price * (100 - (int) ($key->promotion ?? 0)) / 100,
                    2,
                );
                $unitPrices[$key->id] = $unitPrice;
                $totalCents += (int) round($unitPrice * 100);
            }

            // Les frais s'ajoutent au total que Stripe encaisse : le webhook vérifie ce montant.
            $feeCents = ServiceFee::totalCents($unitPrices);
            $totalCents += $feeCents;

            $minutes = (int) config('services.stripe.reservation_minutes', 32);
            if ($minutes < 32 || $minutes > 1440) {
                throw new \LogicException('La durée de réservation Stripe doit être comprise entre 32 et 1440 minutes.');
            }

            $checkout = PaymentCheckout::query()->create([
                'user_id' => $user->id,
                'total_price' => $totalCents / 100,
                'service_fee' => $feeCents / 100,
                'status' => 'pending',
                'expires_at' => now()->addMinutes($minutes),
                'withdrawal_waived_at' => now(),
                'withdrawal_waiver_version' => $waiverVersion,
            ]);

            foreach ($keys as $key) {
                $key->status = GameKeyStatus::RESERVED;
                $key->save();
                $checkout->items()->create([
                    'game_key_id' => $key->id,
                    'unit_price' => $unitPrices[$key->id],
                ]);
            }

            return $checkout->load('items.gameKey.game');
        });
    }

    public function complete(
        PaymentCheckout $checkout,
        ?string $paymentIntentId,
        ?int $amountTotal,
        ?string $currency,
    ): ?Order {
        $created = false;
        $replayed = false;

        $order = DB::transaction(function () use ($checkout, $paymentIntentId, $amountTotal, $currency, &$created, &$replayed): ?Order {
            $checkout = PaymentCheckout::query()->lockForUpdate()->findOrFail($checkout->id);

            if ($checkout->status === 'paid') {
                $replayed = true;

                return $checkout->order;
            }

            if ($checkout->status !== 'pending') {
                return null;
            }

            if ($amountTotal !== (int) round((float) $checkout->total_price * 100)
                || strtolower((string) $currency) !== strtolower((string) config('services.stripe.currency', 'eur'))) {
                return null;
            }

            $items = $checkout->items()->orderBy('game_key_id')->lockForUpdate()->get();
            $keys = GamesKeys::query()
                ->whereIn('id', $items->pluck('game_key_id'))
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($items->isEmpty()
                || $keys->count() !== $items->count()
                || $keys->contains(fn (GamesKeys $key): bool => $key->status !== GameKeyStatus::RESERVED)) {
                return null;
            }

            $order = Order::query()->create([
                'user_id' => $checkout->user_id,
                'total_price' => $checkout->total_price,
                'service_fee' => $checkout->service_fee,
                'status' => StatusEnum::PAID,
                'paid_at' => now(),
                'withdrawal_waived_at' => $checkout->withdrawal_waived_at,
                'withdrawal_waiver_version' => $checkout->withdrawal_waiver_version,
            ]);

            $prices = $items->mapWithKeys(fn ($item): array => [
                $item->game_key_id => ['unit_price' => $item->unit_price],
            ])->all();
            $order->gameKeys()->attach($prices);

            foreach ($keys as $key) {
                $key->status = GameKeyStatus::SOLD;
                $key->save();
            }

            Cart::query()
                ->where('user_id', $checkout->user_id)
                ->first()
                ?->items()
                ->whereIn('game_key_id', $items->pluck('game_key_id'))
                ->delete();

            $checkout->update([
                'status' => 'paid',
                'order_id' => $order->id,
                'stripe_payment_intent_id' => $paymentIntentId,
            ]);

            $created = true;

            return $order;
        });

        // Un rejeu (webhook, page de succès) rappelle aussi le notifier : il est
        // idempotent (`alreadySent` + index unique) et rattrape une notification
        // perdue entre le commit et l'envoi.
        if (($created || $replayed) && $order !== null) {
            $this->notifySellers($order);
        }

        return $order;
    }

    /**
     * Le paiement est acquis : une panne de notification ne doit pas l'annuler.
     */
    private function notifySellers(Order $order): void
    {
        try {
            app(SaleNotifier::class)->notifyOrder($order);
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    /**
     * Payé chez Stripe mais impossible à rapprocher du panier : statut terminal,
     * les clés restent réservées jusqu'à un traitement manuel.
     */
    public function markMismatch(PaymentCheckout $checkout): bool
    {
        return PaymentCheckout::query()
            ->whereKey($checkout->id)
            ->where('status', 'pending')
            ->update(['status' => 'mismatch']) > 0;
    }

    public function hasPending(User $user): bool
    {
        return PaymentCheckout::query()
            ->where('user_id', $user->id)
            ->where('status', 'pending')
            ->exists();
    }

    /**
     * Règle les checkouts encore en attente de l'utilisateur (retour de Stripe
     * sans « annuler ») : payé, il est finalisé ; sinon la session est expirée
     * côté Stripe puis les clés sont libérées.
     */
    public function settlePending(User $user, StripePaymentService $stripe): void
    {
        $pending = PaymentCheckout::query()
            ->where('user_id', $user->id)
            ->where('status', 'pending')
            ->get();

        foreach ($pending as $checkout) {
            try {
                if ($checkout->stripe_session_id === null) {
                    $this->release($checkout, 'canceled');

                    continue;
                }

                $session = $stripe->retrieveCheckout($checkout->stripe_session_id);
                if ($session['status'] === 'open') {
                    $session = $stripe->expireCheckout($checkout->stripe_session_id);
                }

                if ($session['payment_status'] === 'paid') {
                    $this->complete($checkout, $session['payment_intent'], $session['amount_total'], $session['currency']);
                } elseif ($session['status'] === 'expired') {
                    $this->release($checkout, 'canceled');
                }
            } catch (Throwable $exception) {
                // Stripe injoignable : les clés restent réservées jusqu'à l'expiration normale.
                report($exception);
            }
        }
    }

    public function release(PaymentCheckout $checkout, string $status): bool
    {
        if (! in_array($status, ['canceled', 'expired', 'failed'], true)) {
            throw new \InvalidArgumentException('Statut de checkout invalide.');
        }

        return DB::transaction(function () use ($checkout, $status): bool {
            $checkout = PaymentCheckout::query()->lockForUpdate()->findOrFail($checkout->id);

            if ($checkout->status !== 'pending') {
                return false;
            }

            $keyIds = $checkout->items()->pluck('game_key_id');
            GamesKeys::query()
                ->whereIn('id', $keyIds)
                ->where('status', GameKeyStatus::RESERVED)
                ->update(['status' => GameKeyStatus::AVAILABLE]);
            $checkout->update(['status' => $status]);

            return true;
        });
    }
}
