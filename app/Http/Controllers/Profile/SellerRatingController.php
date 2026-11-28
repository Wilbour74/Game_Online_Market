<?php

namespace App\Http\Controllers\Profile;

use App\Http\Controllers\Controller;
use App\Http\Requests\SellerRatingRequest;
use App\Models\Order;
use App\Models\User;
use App\Services\SellerRatingService;
use Illuminate\Http\RedirectResponse;

class SellerRatingController extends Controller
{
    /**
     * Crée ou modifie la note : une seule par commande et par vendeur.
     */
    public function update(SellerRatingRequest $request, SellerRatingService $ratings, Order $order, User $seller): RedirectResponse
    {
        // Vendeur étranger à la commande, stock ggdeals, ou acheteur lui-même vendeur : rien à noter.
        abort_unless($ratings->sellerIds($order)->contains($seller->id), 404);

        $ratings->rate($order, $seller, (int) $request->validated('rating'), $request->validated('comment'));

        return back()->with('success', 'Merci, ta note est enregistrée.');
    }
}
