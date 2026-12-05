<?php

namespace App\Http\Controllers;

use App\Services\CartService;
use App\Services\PaymentCheckoutService;
use App\Services\StripePaymentService;
use App\Support\WithdrawalWaiver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class CartController extends Controller
{
    public function state(Request $request, CartService $cart): JsonResponse
    {
        return response()->json($cart->state($cart->current($request)));
    }

    public function store(Request $request, CartService $cart): JsonResponse
    {
        $validated = $request->validate([
            'offer_id' => ['required', 'integer', 'min:1'],
        ]);

        if (! $cart->add($request, (int) $validated['offer_id'])) {
            return response()->json([
                'message' => 'Cette offre n’est plus disponible.',
            ], 422);
        }

        return response()->json($cart->state($cart->current($request)));
    }

    public function import(Request $request, CartService $cart): JsonResponse
    {
        $validated = $request->validate([
            'offer_ids' => ['required', 'array', 'max:100'],
            'offer_ids.*' => ['required', 'integer', 'min:1', 'distinct'],
        ]);

        $cart->import($request, array_map('intval', $validated['offer_ids']));

        return response()->json($cart->state($cart->current($request)));
    }

    public function destroy(Request $request, int $offerId, CartService $cart): JsonResponse
    {
        abort_unless($offerId > 0, 404);

        $cart->remove($request, $offerId);

        return response()->json($cart->state($cart->current($request)));
    }

    public function clear(Request $request, CartService $cart): JsonResponse
    {
        $cart->clear($request);

        return response()->json($cart->state($cart->current($request)));
    }

    public function checkout(
        Request $request,
        CartService $cart,
        PaymentCheckoutService $checkoutService,
        StripePaymentService $stripe,
    ): Response|RedirectResponse {
        if ($request->user() === null) {
            return redirect()->guest(route('login'))
                ->with('error', 'Connecte-toi pour continuer vers le paiement.');
        }

        $guestCount = $cart->guestItemCount($request);
        if ($guestCount > 0) {
            $userCart = $cart->current($request);

            return Inertia::render('Cart/Resolve', [
                'guestCount' => $guestCount,
                'accountCount' => $userCart->items()->count(),
            ]);
        }

        // Retour de Stripe sans « annuler » : libère les clés encore réservées par l'utilisateur.
        if ($checkoutService->hasPending($request->user()) && $stripe->isConfigured()) {
            $checkoutService->settlePending($request->user(), $stripe);
        }

        $userCart = $cart->current($request);
        $state = $cart->state($userCart);

        if ($state['count'] === 0) {
            return redirect()->route('games.index')->with('error', 'Ton panier est vide.');
        }

        if (collect($state['items'])->contains(fn (array $item): bool => ! $item['available'])) {
            return redirect()->route('games.index')->with(
                'error',
                'Une ou plusieurs offres ne sont plus disponibles. Vérifie ton panier avant de recommencer.',
            );
        }

        return Inertia::render('Cart/Checkout', [
            'cart' => $state,
            'waiver' => WithdrawalWaiver::payload(),
        ]);
    }

    public function resolve(Request $request, CartService $cart): RedirectResponse
    {
        $validated = $request->validate([
            'choice' => ['required', Rule::in(['discard_guest', 'transfer_guest'])],
        ]);

        $cart->resolveGuestCart($request, $validated['choice']);

        return redirect()->route('cart.checkout');
    }
}
