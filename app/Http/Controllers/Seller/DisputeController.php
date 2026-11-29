<?php

namespace App\Http\Controllers\Seller;

use App\Http\Controllers\Controller;
use App\Models\KeyReport;
use App\Models\KeyReportMessage;
use App\Services\DisputePresenter;
use App\Services\DisputeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Litiges sur les clés du vendeur connecté : il remplace, rembourse ou conteste
 * dans les 72 h. Le stock ggdeals (sans vendeur) n'apparaît jamais ici.
 */
class DisputeController extends Controller
{
    private const PER_PAGE = 10;

    public function index(Request $request, DisputePresenter $presenter, DisputeService $disputes): Response
    {
        $query = KeyReport::query()
            ->where('seller_id', $request->user()->id)
            ->with(['gameKey.game', 'seller.sellerProfile', 'messages'])
            // À répondre d'abord, par échéance ; puis en arbitrage ; puis les litiges traités.
            ->orderByRaw("CASE status WHEN 'open' THEN 0 WHEN 'seller_replied' THEN 1 ELSE 2 END")
            ->orderBy('respond_before')
            ->orderBy('id');

        $page = $this->paginated($query, self::PER_PAGE);
        $presenter->preload($page->items());

        return Inertia::render('Seller/Disputes/Index', [
            'disputes' => $page->through(
                fn (KeyReport $report): array => [
                    ...$presenter->card($report, KeyReportMessage::SELLER),
                    'can_respond' => $request->user()->can('respond', $report),
                    'urls' => [
                        'replace' => route('seller.disputes.replace', $report),
                        'refund' => route('seller.disputes.refund', $report),
                        'contest' => route('seller.disputes.contest', $report),
                    ],
                ],
            ),
            'respond_within_hours' => KeyReport::RESPOND_WITHIN_HOURS,
            'stripe_ready' => $disputes->stripeIsConfigured(),
        ]);
    }

    public function replace(Request $request, KeyReport $report, DisputeService $disputes): RedirectResponse
    {
        Gate::authorize('respond', $report);

        $data = $request->validate([
            'code' => ['bail', 'required', 'string', 'max:64'],
        ], [
            'code.required' => 'Saisis le nouveau code de la clé.',
            'code.max' => 'Le code de la clé ne doit pas dépasser 64 caractères.',
        ]);

        $disputes->replace($report, $data['code'], KeyReportMessage::SELLER, $request->user());

        return back()->with('success', 'La clé est remplacée : l’acheteur retrouve le nouveau code dans sa commande.');
    }

    public function refund(Request $request, KeyReport $report, DisputeService $disputes): RedirectResponse
    {
        Gate::authorize('respond', $report);

        $refunded = $disputes->refund($report, KeyReportMessage::SELLER, $request->user());

        return back()->with('success', $refunded
            ? 'L’acheteur est remboursé par Stripe.'
            : 'Cet acheteur était déjà remboursé : rien n’a été débité une seconde fois.');
    }

    public function contest(Request $request, KeyReport $report, DisputeService $disputes): RedirectResponse
    {
        Gate::authorize('respond', $report);

        $data = $request->validate([
            'message' => ['required', 'string', 'max:'.KeyReport::DESCRIPTION_MAX],
        ], [
            'message.required' => 'Explique pourquoi tu contestes ce signalement.',
            'message.max' => 'Le message ne doit pas dépasser '.KeyReport::DESCRIPTION_MAX.' caractères.',
        ]);

        $disputes->contest($report, $data['message'], $request->user());

        return back()->with('success', 'Ta contestation est envoyée : un administrateur tranche.');
    }
}
