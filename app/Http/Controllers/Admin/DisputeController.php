<?php

namespace App\Http\Controllers\Admin;

use App\Enums\KeyReportStatus;
use App\Http\Controllers\Controller;
use App\Models\KeyReport;
use App\Models\KeyReportMessage;
use App\Services\DisputePresenter;
use App\Services\DisputeService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Arbitrage des litiges : ceux que le vendeur conteste, ceux dont l'échéance de
 * 72 h est passée, et ceux du stock ggdeals, auxquels seul un admin répond.
 */
class DisputeController extends Controller
{
    private const PER_PAGE = 10;

    public function index(Request $request, DisputePresenter $presenter, DisputeService $disputes): Response
    {
        Gate::authorize('viewAny', KeyReport::class);

        $view = $request->query('vue') === 'traites' ? 'traites' : 'a-traiter';

        $query = KeyReport::query()
            ->with(['gameKey.game', 'seller.sellerProfile', 'messages'])
            ->when(
                $view === 'traites',
                fn (Builder $reports) => $reports->resolved()->orderByDesc('resolved_at'),
                fn (Builder $reports) => $reports->toArbitrate()->orderBy('respond_before'),
            )
            ->orderBy('id');

        $page = $this->paginated($query, self::PER_PAGE);
        $presenter->preload($page->items());

        return Inertia::render('Admin/Disputes/Index', [
            'disputes' => $page->through(
                fn (KeyReport $report): array => [
                    ...$presenter->card($report, KeyReportMessage::ADMIN),
                    'can_arbitrate' => $request->user()->can('arbitrate', $report),
                    'is_expired' => ! $report->status->isResolved() && $report->respond_before->isPast(),
                    'is_contested' => $report->status === KeyReportStatus::SELLER_REPLIED,
                    'urls' => [
                        'refund' => route('admin.disputes.refund', $report),
                        'reject' => route('admin.disputes.reject', $report),
                        'replace' => route('admin.disputes.replace', $report),
                        'request_replacement' => route('admin.disputes.request-replacement', $report),
                    ],
                ],
            ),
            'view' => $view,
            'stripe_ready' => $disputes->stripeIsConfigured(),
        ]);
    }

    public function refund(Request $request, KeyReport $report, DisputeService $disputes): RedirectResponse
    {
        Gate::authorize('arbitrate', $report);

        $refunded = $disputes->refund($report, KeyReportMessage::ADMIN, $request->user());

        return back()->with('success', $refunded
            ? 'L’acheteur est remboursé par Stripe.'
            : 'Cet acheteur était déjà remboursé : rien n’a été débité une seconde fois.');
    }

    public function reject(Request $request, KeyReport $report, DisputeService $disputes): RedirectResponse
    {
        Gate::authorize('arbitrate', $report);

        $data = $request->validate([
            'reason' => ['required', 'string', 'max:'.KeyReport::DESCRIPTION_MAX],
        ], [
            'reason.required' => 'Indique le motif du rejet : l’acheteur et le vendeur le liront.',
            'reason.max' => 'Le motif ne doit pas dépasser '.KeyReport::DESCRIPTION_MAX.' caractères.',
        ]);

        $disputes->reject($report, $data['reason'], $request->user());

        return back()->with('success', 'Signalement rejeté.');
    }

    /**
     * Stock ggdeals : sans vendeur, l'admin remplace lui-même le code.
     */
    public function replace(Request $request, KeyReport $report, DisputeService $disputes): RedirectResponse
    {
        Gate::authorize('arbitrate', $report);
        abort_unless($report->seller_id === null, 403);

        $data = $request->validate([
            'code' => ['bail', 'required', 'string', 'max:64'],
        ], [
            'code.required' => 'Saisis le nouveau code de la clé.',
            'code.max' => 'Le code de la clé ne doit pas dépasser 64 caractères.',
        ]);

        $disputes->replace($report, $data['code'], KeyReportMessage::ADMIN, $request->user());

        return back()->with('success', 'La clé est remplacée : l’acheteur retrouve le nouveau code dans sa commande.');
    }

    /**
     * Clé d'un vendeur : l'admin lui redonne 72 h pour la remplacer.
     */
    public function requestReplacement(Request $request, KeyReport $report, DisputeService $disputes): RedirectResponse
    {
        Gate::authorize('arbitrate', $report);

        $data = $request->validate([
            'note' => ['nullable', 'string', 'max:'.KeyReport::DESCRIPTION_MAX],
        ]);

        $disputes->requestReplacement($report, $data['note'] ?? null, $request->user());

        return back()->with('success', 'Remplacement demandé au vendeur.');
    }
}
