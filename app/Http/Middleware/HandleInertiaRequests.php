<?php

namespace App\Http\Middleware;

use App\Enums\KeyReportStatus;
use App\Enums\UserRole;
use App\Models\KeyReport;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that is loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determine the current asset version.
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'auth' => [
                'user' => $this->authUser($request->user()),
            ],
            'dispute_counts' => fn (): ?array => $this->disputeCounts($request->user()),
            'flash' => fn (): array => [
                'success' => $request->session()->get('success'),
                'error' => $request->session()->get('error'),
            ],
        ];
    }

    /**
     * Pastilles du menu : litiges qui attendent le vendeur connecté (`open`), et
     * ceux qu'un admin doit trancher. Évalué seulement par les pages de compte.
     *
     * @return array{seller: int, admin: int}|null
     */
    private function disputeCounts(?User $user): ?array
    {
        if ($user === null || ! $user->hasRole(UserRole::SELLER)) {
            return null;
        }

        return [
            'seller' => KeyReport::query()->where('seller_id', $user->id)->where('status', KeyReportStatus::OPEN)->count(),
            'admin' => $user->isAdmin() ? KeyReport::query()->toArbitrate()->count() : 0,
        ];
    }

    /**
     * Liste blanche : ce tableau part dans le HTML de chaque page.
     *
     * @return array<string, mixed>|null
     */
    private function authUser(?User $user): ?array
    {
        if ($user === null) {
            return null;
        }

        return [
            'id' => $user->id,
            'name' => $user->name,
            'firstname' => $user->firstname,
            'lastname' => $user->lastname,
            'email' => $user->email,
            'email_verified_at' => $user->email_verified_at?->toIso8601String(),
            'role' => $user->role->value,
            'seller_status' => $user->seller_status?->value,
        ];
    }
}
