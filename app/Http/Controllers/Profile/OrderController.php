<?php

namespace App\Http\Controllers\Profile;

use App\Http\Controllers\Controller;
use App\Http\Requests\OrderListRequest;
use App\Models\GamesKeys;
use App\Models\Order;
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

    public function show(Order $order): Response
    {
        Gate::authorize('view', $order);

        $order->load(['gameKeys.game', 'gameKeys.user:id,role,anonymized_at', 'gameKeys.user.sellerProfile:id,user_id,type,pseudo,company_name']);

        return Inertia::render('Profile/Orders/Show', [
            'order' => [
                'id' => $order->id,
                'created_at' => $order->created_at?->toIso8601String(),
                'paid_at' => $order->paid_at?->toIso8601String(),
                'expires_at' => $order->expires_at?->toIso8601String(),
                'withdrawal_waived_at' => $order->withdrawal_waived_at?->toIso8601String(),
                'total_price' => (float) $order->total_price,
                'status' => $order->status->value,
                'lines' => $order->gameKeys
                    ->map(fn (GamesKeys $key): array => [
                        'id' => $key->pivot->id,
                        'game_name' => $key->game->name,
                        'game_image' => $key->game->image,
                        'unit_price' => (float) $key->pivot->unit_price,
                        'seller_name' => $key->user?->sellerPublicName() ?? 'ggdeals',
                        'launcher' => $key->launcher->value,
                        'launcher_label' => $key->launcher->label(),
                        'code' => $order->isPaid() ? $key->code : null,
                    ])
                    ->values(),
            ],
        ]);
    }
}
