<?php

namespace App\Http\Controllers;

use App\Http\Requests\StartPaymentRequest;
use App\Models\PaymentCheckout;
use App\Services\CartService;
use App\Services\PaymentCheckoutService;
use App\Services\StripePaymentService;
use App\Support\WithdrawalWaiver;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Stripe\Exception\ApiErrorException;
use Stripe\Exception\SignatureVerificationException;
use Symfony\Component\HttpFoundation\Response;

class PaymentController extends Controller
{
    public function start(
        StartPaymentRequest $request,
        CartService $cartService,
        PaymentCheckoutService $checkoutService,
        StripePaymentService $stripe,
    ): Response|RedirectResponse {
        if (! $stripe->isConfigured()) {
            return redirect()->route('cart.checkout')->with(
                'error',
                'Le paiement n’est pas disponible pour le moment. La configuration Stripe est incomplète.',
            );
        }

        $checkoutService->settlePending($request->user(), $stripe);

        $checkout = $checkoutService->reserveCart(
            $cartService->current($request),
            $request->user(),
            WithdrawalWaiver::VERSION,
        );

        if ($checkout === null) {
            return redirect()->route('cart.checkout')->with(
                'error',
                'Ton panier est vide ou une offre n’est plus disponible. Vérifie-le avant de réessayer.',
            );
        }

        try {
            $session = $stripe->createCheckout($checkout, $request->user());
            $checkout->update(['stripe_session_id' => $session['id']]);
        } catch (ApiErrorException $exception) {
            $checkoutService->release($checkout, 'failed');
            Log::error('Stripe Checkout session creation failed.', [
                'checkout_id' => $checkout->id,
                'exception' => $exception->getMessage(),
            ]);

            return redirect()->route('cart.checkout')->with(
                'error',
                'Stripe n’a pas pu démarrer le paiement. Ton panier est conservé ; réessaie.',
            );
        }

        return Inertia::location($session['url']);
    }

    public function success(
        Request $request,
        PaymentCheckoutService $checkoutService,
        StripePaymentService $stripe,
    ): RedirectResponse {
        $validated = $request->validate(['session_id' => ['required', 'string', 'max:255']]);
        $checkout = PaymentCheckout::query()
            ->where('user_id', $request->user()->id)
            ->where('stripe_session_id', $validated['session_id'])
            ->firstOrFail();

        try {
            $session = $stripe->retrieveCheckout($checkout->stripe_session_id);
        } catch (ApiErrorException $exception) {
            Log::error('Unable to verify Stripe Checkout return.', [
                'checkout_id' => $checkout->id,
                'exception' => $exception->getMessage(),
            ]);

            return redirect()->route('cart.checkout')->with(
                'error',
                'Le paiement n’a pas pu être vérifié. Ton panier est conservé.',
            );
        }

        if ($session['id'] !== $checkout->stripe_session_id || $session['payment_status'] !== 'paid') {
            return redirect()->route('cart.checkout')->with(
                'error',
                'Le paiement n’est pas encore confirmé. Aucun achat n’a été enregistré.',
            );
        }

        $order = $checkoutService->complete(
            $checkout,
            $session['payment_intent'],
            $session['amount_total'],
            $session['currency'],
        );

        if ($order === null) {
            return redirect()->route('cart.checkout')->with(
                'error',
                'Le montant payé n’a pas pu être rapproché de ton panier. Contacte le support.',
            );
        }

        return redirect()->route('profile.orders.show', $order)
            ->with('success', 'Paiement confirmé. Ta commande est disponible.');
    }

    public function cancel(
        Request $request,
        PaymentCheckoutService $checkoutService,
        StripePaymentService $stripe,
    ): RedirectResponse {
        $validated = $request->validate(['session_id' => ['required', 'string', 'max:255']]);
        $checkout = PaymentCheckout::query()
            ->where('user_id', $request->user()->id)
            ->where('stripe_session_id', $validated['session_id'])
            ->firstOrFail();

        if ($checkout->status !== 'pending') {
            return redirect()->route('cart.checkout')
                ->with('error', 'Cette session de paiement n’est plus active.');
        }

        try {
            $session = $stripe->expireCheckout($checkout->stripe_session_id);
        } catch (ApiErrorException $exception) {
            Log::error('Unable to cancel Stripe Checkout session.', [
                'checkout_id' => $checkout->id,
                'exception' => $exception->getMessage(),
            ]);

            return redirect()->route('cart.checkout')->with(
                'error',
                'La session de paiement n’a pas pu être annulée. Les clés restent réservées temporairement.',
            );
        }

        if ($session['payment_status'] === 'paid') {
            $order = $checkoutService->complete(
                $checkout,
                $session['payment_intent'],
                $session['amount_total'],
                $session['currency'],
            );

            if ($order !== null) {
                return redirect()->route('profile.orders.show', $order)
                    ->with('success', 'Paiement confirmé. Ta commande est disponible.');
            }
        }

        $checkoutService->release($checkout, 'canceled');

        return redirect()->route('cart.checkout')
            ->with('status', 'Paiement annulé. Ton panier a été conservé.');
    }

    public function webhook(
        Request $request,
        PaymentCheckoutService $checkoutService,
        StripePaymentService $stripe,
    ): Response {
        try {
            $event = $stripe->verifyWebhook(
                $request->getContent(),
                (string) $request->header('Stripe-Signature'),
            );
        } catch (SignatureVerificationException|\UnexpectedValueException|\LogicException $exception) {
            Log::warning('Stripe webhook could not be verified.', [
                'exception' => $exception->getMessage(),
            ]);

            return response('Invalid webhook signature or configuration.', 400);
        }

        if (! in_array($event['type'], [
            'checkout.session.completed',
            'checkout.session.async_payment_succeeded',
        ], true)) {
            return response('Webhook ignored.', 200);
        }

        $session = $event['session'];
        if (($session['payment_status'] ?? null) !== 'paid'
            || ! is_numeric($session['checkout_id'] ?? null)) {
            return response('Payment is not complete.', 200);
        }

        $checkout = PaymentCheckout::query()
            ->whereKey((int) $session['checkout_id'])
            ->where('stripe_session_id', $session['id'])
            ->first();

        if ($checkout === null) {
            return response('Checkout not found.', 404);
        }

        $order = $checkoutService->complete(
            $checkout,
            $session['payment_intent'],
            is_numeric($session['amount_total'] ?? null) ? (int) $session['amount_total'] : null,
            is_string($session['currency'] ?? null) ? $session['currency'] : null,
        );

        if ($order === null) {
            Log::error('Paid Stripe session did not match its reserved checkout.', [
                'checkout_id' => $checkout->id,
                'stripe_session_id' => $session['id'],
            ]);

            return response('Paid checkout could not be finalized.', 409);
        }

        return response('Webhook processed.', 200);
    }
}
