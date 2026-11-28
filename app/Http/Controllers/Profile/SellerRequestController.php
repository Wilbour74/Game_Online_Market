<?php

namespace App\Http\Controllers\Profile;

use App\Enums\SellerStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Profile\SellerProfileStepRequest;
use App\Http\Requests\Profile\SubmitSellerRequestRequest;
use App\Models\SellerProfile;
use App\Models\User;
use App\Services\SellerProfileService;
use App\Services\UserAccountService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Parcours « Devenir vendeur » en 4 étapes. Chaque étape est enregistrée dans
 * un brouillon : l'utilisateur reprend où il s'est arrêté.
 */
class SellerRequestController extends Controller
{
    public function create(Request $request, SellerProfileService $profiles): Response
    {
        Gate::authorize('requestSellerRole', User::class);

        $user = $request->user();
        $profile = $profiles->profileFor($user);
        $furthest = $profiles->furthestStep($profile);
        $step = min(max($request->integer('etape', $furthest), 1), $furthest);

        return Inertia::render('Profile/SellerRequest', [
            'step' => $step,
            'furthest' => $furthest,
            'status' => $user->seller_status?->value,
            'completing' => $user->role === UserRole::SELLER,
            'rejection_reason' => $profile->rejection_reason,
            'profile' => [
                'type' => $profile->type?->value,
                'firstname' => $profile->firstname,
                'lastname' => $profile->lastname,
                'birth_date' => $profile->birth_date?->toDateString(),
                'address_line' => $profile->address_line,
                'postal_code' => $profile->postal_code,
                'city' => $profile->city,
                'phone' => $profile->phone,
                'pseudo' => $profile->pseudo,
                'company_name' => $profile->company_name,
                'siren' => $profile->siren,
                'contact_email' => $profile->contact_email,
                'has_document' => $profile->hasIdentityDocument(),
                // L'IBAN complet ne revient jamais dans la page.
                'iban_masked' => $profile->maskedIban(),
            ],
        ]);
    }

    public function saveStep(SellerProfileStepRequest $request, SellerProfileService $profiles): RedirectResponse
    {
        $user = $request->user();
        $step = $request->step();

        if ($user->seller_status === SellerStatus::PENDING) {
            return back()->with('error', 'Ta demande est en attente de validation : tu ne peux plus la modifier.');
        }

        $furthest = $profiles->furthestStep($profiles->profileFor($user));

        if ($step > $furthest) {
            return $this->toStep($furthest)->with('error', 'Termine d\'abord l\'étape précédente.');
        }

        $profiles->saveStep(
            $user,
            $step,
            $request->safe()->except('identity_document'),
            $request->file('identity_document'),
        );

        return $this->toStep(min($step + 1, SellerProfile::STEPS));
    }

    public function store(SubmitSellerRequestRequest $request, SellerProfileService $profiles, UserAccountService $accounts): RedirectResponse
    {
        $user = $request->user();
        $furthest = $profiles->furthestStep($profiles->profileFor($user));

        if ($furthest < SellerProfile::STEPS) {
            return $this->toStep($furthest)->with('error', 'Ton dossier est incomplet : termine les étapes précédentes.');
        }

        DB::transaction(function () use ($user, $profiles, $accounts): void {
            $profiles->acceptCommitments($user);
            $accounts->requestSellerRole($user);
        });

        if ($user->refresh()->role === UserRole::SELLER) {
            return redirect()->route('seller.keys.index')->with('success', 'Ton profil vendeur est complet : tu peux ajouter des clés.');
        }

        return redirect()->route('profile.edit')->with('success', 'Ta demande a été envoyée à l\'équipe ggdeals.');
    }

    private function toStep(int $step): RedirectResponse
    {
        return redirect()->route('profile.seller-request.create', ['etape' => $step]);
    }
}
