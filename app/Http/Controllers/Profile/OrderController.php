<?php

namespace App\Http\Controllers\Profile;

use App\Enums\KeyReportStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\OrderListRequest;
use App\Models\GamesKeys;
use App\Models\Order;
use App\Models\SellerRating;
use App\Services\DisputeService;
use App\Services\KeyReportService;
use App\Services\SellerLabel;
use App\Services\SellerRatingService;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class OrderController extends Controller
{
    private const PER_PAGE = 10;

    public function index(OrderListRequest $request): Response
    {
        $status = $request->validated('status');

        $query = $request->user()->orders()
            ->withCount('gameKeys as items_count')
            ->when($status, fn ($query) => $query->where('status', $status))
            ->latest()
            ->orderByDesc('id');

        return Inertia::render('Profile/Orders/Index', [
            'orders' => $this->paginated($query, self::PER_PAGE)->through(fn (Order $order): array => [
                'id' => $order->id,
                'created_at' => $order->created_at?->toIso8601String(),
                'paid_at' => $order->paid_at?->toIso8601String(),
                'total_price' => (float) $order->total_price,
                'status' => $order->status->value,
                'items_count' => $order->items_count,
            ]),
            'filters' => ['status' => $status],
        ]);
    }

    public function show(Order $order, SellerRatingService $ratings, KeyReportService $reports, DisputeService $disputes): Response
    {
        Gate::authorize('view', $order);

        $order->load(['gameKeys.game', 'gameKeys.user:id,role,anonymized_at', 'gameKeys.user.sellerProfile:id,user_id,type,pseudo,company_name', 'gameKeys.keyReport']);

        $guaranteeEndsAt = $reports->deadline($order);

        // Montant rendu à l'acheteur, par clé remboursée (prix + part des frais).
        $refundedReports = $order->gameKeys
            ->map(fn (GamesKeys $key) => $key->keyReport)
            ->filter(fn ($report): bool => $report !== null && $report->status === KeyReportStatus::REFUNDED);
        $refundCents = $disputes->refundCentsFor($refundedReports);
        $refundedByKey = $refundedReports->mapWithKeys(fn ($report): array => [$report->game_key_id => ($refundCents[$report->id] ?? 0) / 100]);

        return Inertia::render('Profile/Orders/Show', [
            'order' => [
                'id' => $order->id,
                'created_at' => $order->created_at?->toIso8601String(),
                'paid_at' => $order->paid_at?->toIso8601String(),
                'expires_at' => $order->expires_at?->toIso8601String(),
                'withdrawal_waived_at' => $order->withdrawal_waived_at?->toIso8601String(),
                'total_price' => (float) $order->total_price,
                'service_fee' => (float) $order->service_fee,
                'refunded_total' => (float) $refundedByKey->sum(),
                'status' => $order->status->value,
                'seller_ratings' => $this->sellerRatings($order, $ratings),
                // Délai de garantie : le bouton « Signaler un problème » n'existe que pendant ce délai.
                'guarantee' => [
                    'days' => $reports->guaranteeDays(),
                    'ends_at' => $guaranteeEndsAt?->toIso8601String(),
                    'active' => $reports->isWithinGuarantee($order),
                ],
                'lines' => $order->gameKeys
                    ->map(fn (GamesKeys $key): array => [
                        'id' => $key->pivot->id,
                        'game_key_id' => $key->id,
                        'game_name' => $key->game->name,
                        'game_image' => $key->game->image,
                        'unit_price' => (float) $key->pivot->unit_price,
                        'seller_name' => SellerLabel::for($key->user),
                        'launcher' => $key->launcher->value,
                        'launcher_label' => $key->launcher->label(),
                        // Une clé remboursée ne s'affiche plus : l'acheteur n'a plus à l'utiliser.
                        'code' => $order->isPaid() && $key->keyReport?->status !== KeyReportStatus::REFUNDED ? $key->code : null,
                        'refunded_amount' => $refundedByKey->get($key->id),
                        'can_report' => $reports->canReport($order, $key, $key->keyReport?->key_code_hash === $key->code_hash),
                        'report_url' => route('profile.orders.keys.report.create', ['order' => $order, 'gameKey' => $key]),
                        'report' => $key->keyReport === null ? null : [
                            'id' => $key->keyReport->id,
                            'status' => $key->keyReport->status->value,
                            'url' => route('profile.reports.show', $key->keyReport),
                        ],
                    ])
                    ->values(),
            ],
        ]);
    }

    /**
     * Un bloc par vendeur de la commande (le stock ggdeals ne se note pas), avec
     * l'état de la note : `locked` avant l'ouverture, `open`, `closed` après la
     * période de modification.
     *
     * @return list<array<string, mixed>>
     */
    private function sellerRatings(Order $order, SellerRatingService $ratings): array
    {
        $window = $ratings->window($order);

        if ($window === null) {
            return [];
        }

        $existing = SellerRating::query()->where('order_id', $order->id)->get()->keyBy('seller_id');
        $state = match (true) {
            now()->lt($window['opens_at']) => 'locked',
            now()->gt($window['closes_at']) => 'closed',
            default => 'open',
        };

        $sellerIds = $ratings->sellerIds($order);

        return $order->gameKeys
            ->whereIn('user_id', $sellerIds->all())
            ->groupBy('user_id')
            ->map(fn ($keys, int $sellerId): array => [
                'seller_id' => $sellerId,
                'seller_name' => $keys->first()->user->sellerPublicName(),
                'games' => $keys->map(fn (GamesKeys $key): string => $key->game->name)->unique()->values()->all(),
                'state' => $state,
                'opens_at' => $window['opens_at']->toIso8601String(),
                'closes_at' => $window['closes_at']->toIso8601String(),
                'rating' => $existing->get($sellerId)?->rating,
                'comment' => $existing->get($sellerId)?->comment,
                'url' => route('profile.orders.ratings.update', ['order' => $order, 'seller' => $sellerId]),
            ])
            ->values()
            ->all();
    }
}
