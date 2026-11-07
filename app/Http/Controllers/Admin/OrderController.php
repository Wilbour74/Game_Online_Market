<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\OrderListRequest;
use App\Models\Order;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class OrderController extends Controller
{
    private const PER_PAGE = 15;

    public function index(OrderListRequest $request): Response
    {
        Gate::authorize('viewAny', Order::class);

        $status = $request->validated('status');

        $query = Order::query()
            ->with('user:id,name')
            ->withCount('gameKeys as items_count')
            ->when($status, fn ($query) => $query->where('status', $status))
            ->latest()
            ->orderByDesc('id');

        return Inertia::render('Admin/Orders/Index', [
            'orders' => $this->paginated($query, self::PER_PAGE)->through(fn (Order $order): array => [
                'id' => $order->id,
                'buyer_name' => $order->user->name,
                'created_at' => $order->created_at?->toIso8601String(),
                'paid_at' => $order->paid_at?->toIso8601String(),
                'total_price' => (float) $order->total_price,
                'status' => $order->status->value,
                'items_count' => $order->items_count,
            ]),
            'filters' => ['status' => $status],
        ]);
    }
}
