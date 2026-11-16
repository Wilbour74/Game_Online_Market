<?php

namespace App\Console\Commands;

use App\Models\PaymentCheckout;
use App\Services\PaymentCheckoutService;
use App\Services\StripePaymentService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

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

        foreach ($checkouts as $checkout) {
            if ($checkout->stripe_session_id === null) {
                $expired += $checkoutService->release($checkout, 'expired') ? 1 : 0;
                continue;
            }

            $session = $stripe->retrieveCheckout($checkout->stripe_session_id);
            if ($session['status'] === 'open') {
                $session = $stripe->expireCheckout($checkout->stripe_session_id);
            }

            if ($session['payment_status'] === 'paid') {
                $checkoutService->complete(
                    $checkout,
                    $session['payment_intent'],
                    $session['amount_total'],
                    $session['currency'],
                );
            } elseif ($session['status'] === 'expired') {
                $expired += $checkoutService->release($checkout, 'expired') ? 1 : 0;
            }
        }

        $this->info("{$expired} session(s) Stripe expirée(s).");

        return self::SUCCESS;
    }
}
