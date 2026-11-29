<?php

namespace App\Http\Controllers;

use App\Enums\SellerStatus;
use App\Enums\UserRole;
use App\Http\Requests\ProfileUpdateRequest;
use App\Services\UserAccountService;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Redirect;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    /**
     * Display the user's profile form.
     */
    public function edit(Request $request): Response
    {
        return Inertia::render('Profile/Edit', [
            'mustVerifyEmail' => $request->user() instanceof MustVerifyEmail,
            'status' => session('status'),
            // Motif du dernier refus d'une demande vendeur, montré au demandeur.
            'seller_rejection_reason' => $request->user()->seller_status === SellerStatus::REJECTED
                ? $request->user()->sellerProfile?->rejection_reason
                : null,
            'saleEmailsEnabled' => $request->user()->hasRole(UserRole::SELLER)
                ? $request->user()->sale_emails_enabled
                : null,
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request, UserAccountService $accounts): RedirectResponse
    {
        $accounts->updateProfile($request->user(), $request->validated());

        return Redirect::route('profile.edit')->with('success', 'Profil mis à jour.');
    }

    /**
     * Coupe ou rétablit les e-mails de vente. Les notifications dans l'espace
     * vendeur ne sont pas concernées.
     */
    public function updateNotifications(Request $request): RedirectResponse
    {
        $validated = $request->validate(['sale_emails_enabled' => ['required', 'boolean']]);

        $request->user()->forceFill($validated)->save();

        return Redirect::route('profile.edit')->with('success', 'Préférences de notification enregistrées.');
    }

    /**
     * Delete the user's account, or anonymize it when it has an order history.
     */
    public function destroy(Request $request, UserAccountService $accounts): RedirectResponse
    {
        $request->validate([
            'password' => ['required', 'current_password'],
        ]);

        $accounts->close($request->user());

        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();
        Inertia::clearHistory();

        return Redirect::to('/')->with('success', 'Votre compte a été supprimé.');
    }
}
