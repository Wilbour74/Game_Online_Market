<?php

namespace App\Http\Controllers\Admin;

use App\Enums\SellerStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ReviewSellerRequestRequest;
use App\Http\Requests\Admin\UpdateUserRoleRequest;
use App\Http\Requests\Admin\UpdateUserSuspensionRequest;
use App\Http\Requests\SearchRequest;
use App\Models\SellerProfile;
use App\Models\User;
use App\Services\UserAccountService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    private const PER_PAGE = 15;

    public function index(SearchRequest $request): Response
    {
        Gate::authorize('viewAny', User::class);

        $search = $request->validated('search');

        $query = User::query()
            ->with('sellerProfile')
            ->when($search, fn ($query) => $query->whereContains(['name', 'firstname', 'lastname', 'email'], $search))
            ->orderByRaw('CASE WHEN seller_status = ? THEN 0 ELSE 1 END', [SellerStatus::PENDING->value])
            ->latest()
            ->orderByDesc('id');

        return Inertia::render('Admin/Users/Index', [
            'users' => $this->paginated($query, self::PER_PAGE)->through(fn (User $user): array => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role->value,
                'seller_status' => $user->seller_status?->value,
                'suspended' => $user->isSuspended(),
                'anonymized' => $user->isAnonymized(),
                'seller_profile' => $this->sellerProfile($user),
                'created_at' => $user->created_at?->toIso8601String(),
            ]),
            'filters' => ['search' => $search],
            'pending_seller_requests' => User::query()
                ->notAnonymized()
                ->where('seller_status', SellerStatus::PENDING)
                ->count(),
        ]);
    }

    public function updateRole(UpdateUserRoleRequest $request, User $user, UserAccountService $accounts): RedirectResponse
    {
        $accounts->changeRole($request->user(), $user, UserRole::from($request->validated('role')));

        return back()->with('success', 'Rôle mis à jour.');
    }

    public function updateSuspension(UpdateUserSuspensionRequest $request, User $user, UserAccountService $accounts): RedirectResponse
    {
        $suspended = $request->boolean('suspended');

        $accounts->setSuspended($request->user(), $user, $suspended);

        return back()->with('success', $suspended ? 'Compte suspendu.' : 'Suspension levée.');
    }

    public function reviewSellerRequest(ReviewSellerRequestRequest $request, User $user, UserAccountService $accounts): RedirectResponse
    {
        $decision = SellerStatus::from($request->validated('decision'));

        $accounts->reviewSellerRequest($user, $decision, $request->validated('reason'));

        return back()->with('success', $decision === SellerStatus::APPROVED ? 'Demande approuvée.' : 'Demande refusée.');
    }

    /**
     * Le dossier complet d'un demandeur, pour l'admin seulement et tant que la
     * demande est en attente : une fois jugée, naissance, téléphone et adresse
     * ne sont plus envoyés. L'IBAN reste masqué et la pièce d'identité s'ouvre
     * par une route protégée.
     *
     * @return array<string, mixed>|null
     */
    private function sellerProfile(User $user): ?array
    {
        $profile = $user->sellerProfile;

        if ($user->isAnonymized() || $user->seller_status !== SellerStatus::PENDING || ! $profile instanceof SellerProfile || ! $profile->isComplete()) {
            return null;
        }

        return [
            'type' => $profile->type->value,
            'type_label' => $profile->type->label(),
            'firstname' => $profile->firstname,
            'lastname' => $profile->lastname,
            'birth_date' => $profile->birth_date?->toDateString(),
            'address' => "{$profile->address_line}, {$profile->postal_code} {$profile->city}",
            'phone' => $profile->phone,
            'pseudo' => $profile->pseudo,
            'company_name' => $profile->company_name,
            'siren' => $profile->siren,
            'contact_email' => $profile->contact_email,
            'iban_masked' => $profile->maskedIban(),
            'document_url' => route('admin.users.identity-document', $user),
            'rejection_reason' => $profile->rejection_reason,
        ];
    }
}
