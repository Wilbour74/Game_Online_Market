<?php

namespace App\Http\Controllers\Profile;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\UserAccountService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class SellerRequestController extends Controller
{
    public function store(Request $request, UserAccountService $accounts): RedirectResponse
    {
        Gate::authorize('requestSellerRole', User::class);

        $accounts->requestSellerRole($request->user());

        return back()->with('success', 'Votre demande a été envoyée à l\'équipe ggdeals.');
    }
}
