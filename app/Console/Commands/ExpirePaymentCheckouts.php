<?php

namespace App\Console\Commands;

use App\Models\PaymentCheckout;
use App\Services\PaymentCheckoutService;
use App\Services\StripePaymentService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

#[Signature('payment-checkouts:expire')]
#[Description('Expire les sessions Stripe échues et libère leurs clés réservées')]
class ExpirePaymentCheckouts extends Command
{
    public function handle(
        PaymentCheckoutService $checkoutService,
        StripePaymentService $stripe,
    ): int {
        $checkouts = PaymentCheckout::query()
            ->where('status', 'pending')
            ->where('expires_at', '<=', now())
            ->orderBy('id')
            ->get();

        $expired = 0;
        $failed = 0;

        foreach ($checkouts as $checkout) {
            try {
                $expired += $this->expire($checkout, $checkoutService, $stripe) ? 1 : 0;
            } catch (Throwable $exception) {
                // Une panne Stripe sur un checkout ne doit pas bloquer les suivants.
                report($exception);
                $failed++;
                $this->error("Checkout #{$checkout->id} en erreur : {$exception->getMessage()}");
            }
        }

        $this->info("{$expired} session(s) Stripe expirée(s).");

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }

    private function expire(PaymentCheckout $checkout, PaymentCheckoutService $checkoutService, StripePaymentService $stripe): bool
    {
        if ($checkout->stripe_session_id === null) {
            return $checkoutService->release($checkout, 'expired');
        }

        $session = $stripe->retrieveCheckout($checkout->stripe_session_id);
        if ($session['status'] === 'open') {
            $session = $stripe->expireCheckout($checkout->stripe_session_id);
        }

        if ($session['payment_status'] === 'paid') {
            $order = $checkoutService->complete(
                $checkout,
                $session['payment_intent'],
                $session['amount_total'],
                $session['currency'],
            );

            if ($order === null) {
                // Payé chez Stripe mais non rapproché : terminal, à traiter à la main.
                $checkoutService->markMismatch($checkout);
                Log::error('Paid Stripe session did not match its reserved checkout.', [
                    'checkout_id' => $checkout->id,
                    'stripe_session_id' => $checkout->stripe_session_id,
                ]);
            }

            return false;
        }

        return $session['status'] === 'expired' && $checkoutService->release($checkout, 'expired');
    }
}
