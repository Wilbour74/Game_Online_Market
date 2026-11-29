<?php

namespace App\Services;

use App\Models\Cart;
use App\Models\GamesKeys;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CartService
{
    public function current(Request $request): Cart
    {
        if ($request->user() instanceof User) {
            return Cart::query()->firstOrCreate(
                ['user_id' => $request->user()->id],
                ['session_token' => null],
            );
        }

        $token = $request->session()->get('guest_cart_token');

        if (! is_string($token) || $token === '') {
            $token = Str::random(64);
            $request->session()->put('guest_cart_token', $token);
        }

        return Cart::query()->firstOrCreate(
            ['session_token' => hash('sha256', $token)],
            ['user_id' => null],
        );
    }

    /**
     * @return array{items: list<array<string, int|float|string|bool|null>>, count: int, subtotal: float, savings: float, service_fee: float, total: float, authenticated: bool}
     */
    public function state(Cart $cart): array
    {
        $items = $cart->items()
            ->with([
                'gameKey:id,game_id,user_id,launcher,price,promotion',
                'gameKey.game:id,name,image,initial_price',
                'gameKey.user:id,role,anonymized_at',
                'gameKey.user.sellerProfile:id,user_id,type,pseudo,company_name',
            ])
            ->orderBy('id')
            ->get();

        $availableIds = GamesKeys::query()
            ->onSale()
            ->whereIn('id', $items->pluck('game_key_id'))
            ->pluck('id')
            ->map(fn (int $id): int => $id)
            ->all();

        $available = array_fill_keys($availableIds, true);
        $subtotalCents = 0;
        $savingsCents = 0;
        $paidPrices = [];
        $serialized = $items
            ->map(function ($item) use ($available, &$subtotalCents, &$savingsCents, &$paidPrices): array {
                $key = $item->gameKey;
                $isAvailable = isset($available[$item->game_key_id]);
                $promotion = $isAvailable ? (int) ($key->promotion ?? 0) : null;
                $price = $isAvailable
                    ? round((float) $key->price * (100 - $promotion) / 100, 2)
                    : null;

                if ($price !== null) {
                    $subtotalCents += (int) round($price * 100);
                    $paidPrices[] = $price;

                    // Économie par rapport au prix officiel, quand l'offre le bat.
                    $initialPrice = $key->game->initial_price;
                    if ($initialPrice !== null && (float) $initialPrice > $price) {
                        $savingsCents += (int) round(((float) $initialPrice - $price) * 100);
                    }
                }

                return [
                    'offerId' => (int) $item->game_key_id,
                    'gameId' => (int) $key->game_id,
                    'gameName' => $key->game->name,
                    'gameImage' => $key->game->image,
                    'seller' => $isAvailable ? ($key->user?->sellerPublicName() ?? 'GGDeals') : null,
                    // Toujours renvoyé, même indisponible : il aide à reconnaître la ligne.
                    'launcher' => $key->launcher->value,
                    'launcherLabel' => $key->launcher->label(),
                    'price' => $price,
                    'promotion' => $promotion,
                    'available' => $isAvailable,
                ];
            })
            ->values()
            ->all();

        $feeCents = ServiceFee::totalCents($paidPrices);

        return [
            'items' => $serialized,
            'count' => count($serialized),
            'subtotal' => $subtotalCents / 100,
            'savings' => $savingsCents / 100,
            'service_fee' => $feeCents / 100,
            // Le même montant que le total encaissé par Stripe.
            'total' => ($subtotalCents + $feeCents) / 100,
            'authenticated' => $cart->user_id !== null,
        ];
    }

    public function add(Request $request, int $offerId): bool
    {
        $cart = $this->current($request);

        return DB::transaction(function () use ($cart, $offerId): bool {
            $cart = Cart::query()->lockForUpdate()->findOrFail($cart->id);
            $offer = GamesKeys::query()
                ->onSale()
                ->whereKey($offerId)
                ->lockForUpdate()
                ->first();

            if ($offer === null) {
                return false;
            }

            $cart->items()->firstOrCreate(['game_key_id' => $offer->id]);

            return true;
        });
    }

    /**
     * @param  list<int>  $offerIds
     */
    public function import(Request $request, array $offerIds): void
    {
        $cart = $this->current($request);
        $offerIds = array_values(array_unique($offerIds));

        DB::transaction(function () use ($cart, $offerIds): void {
            $cart = Cart::query()->lockForUpdate()->findOrFail($cart->id);
            $availableIds = GamesKeys::query()
                ->onSale()
                ->whereIn('id', $offerIds)
                ->pluck('id');

            foreach ($availableIds as $offerId) {
                $cart->items()->firstOrCreate(['game_key_id' => $offerId]);
            }
        });
    }

    public function remove(Request $request, int $offerId): void
    {
        $this->current($request)->items()->where('game_key_id', $offerId)->delete();
    }

    public function clear(Request $request): void
    {
        $this->current($request)->items()->delete();
    }

    public function guestItemCount(Request $request): int
    {
        return $this->guestCart($request)?->items()->count() ?? 0;
    }

    public function resolveGuestCart(Request $request, string $choice): Cart
    {
        $user = $request->user();

        if (! $user instanceof User) {
            throw new \LogicException('Un utilisateur connecté est requis pour fusionner les paniers.');
        }

        if (! in_array($choice, ['discard_guest', 'transfer_guest'], true)) {
            throw new \InvalidArgumentException('Choix de panier invalide.');
        }

        $token = $request->session()->get('guest_cart_token');
        $userCart = Cart::query()->firstOrCreate(
            ['user_id' => $user->id],
            ['session_token' => null],
        );

        if (! is_string($token) || $token === '') {
            return $userCart;
        }

        DB::transaction(function () use ($request, $token, $userCart, $choice): void {
            $lockedUserCart = Cart::query()->lockForUpdate()->findOrFail($userCart->id);
            $guestCart = Cart::query()
                ->where('session_token', hash('sha256', $token))
                ->lockForUpdate()
                ->first();

            if ($guestCart !== null && $guestCart->id !== $lockedUserCart->id) {
                if ($choice === 'transfer_guest') {
                    foreach ($guestCart->items()->pluck('game_key_id') as $offerId) {
                        $lockedUserCart->items()->firstOrCreate(['game_key_id' => $offerId]);
                    }
                }

                $guestCart->delete();
            }

            $request->session()->forget('guest_cart_token');
        });

        return $userCart->fresh();
    }

    private function guestCart(Request $request): ?Cart
    {
        $token = $request->session()->get('guest_cart_token');

        if (! is_string($token) || $token === '') {
            return null;
        }

        return Cart::query()
            ->where('session_token', hash('sha256', $token))
            ->first();
    }
}
