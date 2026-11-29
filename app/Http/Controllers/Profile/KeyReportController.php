<?php

namespace App\Http\Controllers\Profile;

use App\Enums\KeyReportReason;
use App\Http\Controllers\Controller;
use App\Http\Requests\KeyReportRequest;
use App\Models\GamesKeys;
use App\Models\KeyReport;
use App\Models\KeyReportMessage;
use App\Models\Order;
use App\Services\KeyReportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class KeyReportController extends Controller
{
    private const PER_PAGE = 10;

    /**
     * « Mes signalements » : ceux de l'acheteur connecté, du plus récent au plus ancien.
     */
    public function index(Request $request): Response
    {
        $query = KeyReport::query()
            ->whereBelongsTo($request->user(), 'buyer')
            ->with(['gameKey.game', 'seller.sellerProfile'])
            ->latest()
            ->orderByDesc('id');

        return Inertia::render('Profile/Reports/Index', [
            'reports' => $this->paginated($query, self::PER_PAGE)->through(fn (KeyReport $report): array => [
                'id' => $report->id,
                'game_name' => $report->gameKey->game->name,
                'game_image' => $report->gameKey->game->image,
                'seller_name' => $report->seller?->sellerPublicName() ?? 'ggdeals',
                'reason_label' => $report->reason->label(),
                'status' => $report->status->value,
                'created_at' => $report->created_at?->toIso8601String(),
                'respond_before' => $report->status->isResolved() ? null : $report->respond_before?->toIso8601String(),
                'url' => route('profile.reports.show', $report),
            ]),
        ]);
    }

    /**
     * Le formulaire de signalement d'une clé de la commande.
     */
    public function create(Order $order, GamesKeys $gameKey, KeyReportService $reports): Response|RedirectResponse
    {
        Gate::authorize('report', $order);
        $this->ensureKeyBelongsTo($order, $gameKey);

        $existing = KeyReport::query()->where('game_key_id', $gameKey->id)->first();

        if ($existing !== null) {
            return redirect()->route('profile.reports.show', $existing)
                ->with('error', 'Cette clé a déjà été signalée : voici son suivi.');
        }

        if (! $reports->canReport($order, $gameKey, false)) {
            return redirect()->route('profile.orders.show', $order)
                ->with('error', $this->refusalMessage($reports, $order));
        }

        $gameKey->load(['game', 'user.sellerProfile']);

        return Inertia::render('Profile/Reports/Create', [
            'order' => ['id' => $order->id, 'url' => route('profile.orders.show', $order)],
            'line' => [
                'game_name' => $gameKey->game->name,
                'game_image' => $gameKey->game->image,
                'launcher' => $gameKey->launcher->value,
                'launcher_label' => $gameKey->launcher->label(),
                'seller_name' => $gameKey->user?->sellerPublicName() ?? 'ggdeals',
            ],
            'reasons' => KeyReportReason::options(),
            'limits' => [
                'description_max' => KeyReport::DESCRIPTION_MAX,
                'screenshot_max_mb' => KeyReport::SCREENSHOT_MAX_KB / 1024,
            ],
            'guarantee_ends_at' => $reports->deadline($order)?->toIso8601String(),
            'respond_within_hours' => KeyReport::RESPOND_WITHIN_HOURS,
            'store_url' => route('profile.orders.keys.report.store', ['order' => $order, 'gameKey' => $gameKey]),
        ]);
    }

    public function store(KeyReportRequest $request, KeyReportService $reports, Order $order, GamesKeys $gameKey): RedirectResponse
    {
        $this->ensureKeyBelongsTo($order, $gameKey);

        $report = $reports->report(
            $order,
            $gameKey,
            KeyReportReason::from($request->validated('reason')),
            $request->validated('description'),
            $request->file('screenshot'),
        );

        return redirect()->route('profile.reports.show', $report)
            ->with('success', sprintf(
                'Ton signalement est envoyé. %s a %d h pour répondre.',
                $gameKey->user_id === null ? 'ggdeals' : 'Le vendeur',
                KeyReport::RESPOND_WITHIN_HOURS,
            ));
    }

    /**
     * Le suivi d'un signalement : statut et historique des messages.
     */
    public function show(KeyReport $report): Response
    {
        Gate::authorize('view', $report);

        $report->load(['gameKey.game', 'seller.sellerProfile', 'messages.author']);

        $history = $report->messages
            ->map(fn (KeyReportMessage $message): array => [
                'id' => 'm'.$message->id,
                'author' => $this->authorLabel($message->author_role),
                'role' => $message->author_role,
                'body' => $message->body,
                'created_at' => $message->created_at?->toIso8601String(),
            ])
            ->prepend([
                'id' => 'report',
                'author' => $this->authorLabel(KeyReportMessage::BUYER),
                'role' => KeyReportMessage::BUYER,
                'body' => $report->description,
                'created_at' => $report->created_at?->toIso8601String(),
            ])
            ->values();

        return Inertia::render('Profile/Reports/Show', [
            'report' => [
                'id' => $report->id,
                'game_name' => $report->gameKey->game->name,
                'game_image' => $report->gameKey->game->image,
                'launcher_label' => $report->gameKey->launcher->label(),
                'seller_name' => $report->seller?->sellerPublicName() ?? 'ggdeals',
                'reason_label' => $report->reason->label(),
                'status' => $report->status->value,
                'status_label' => $report->status->label(),
                'is_resolved' => $report->status->isResolved(),
                'created_at' => $report->created_at?->toIso8601String(),
                'respond_before' => $report->respond_before?->toIso8601String(),
                'resolved_at' => $report->resolved_at?->toIso8601String(),
                'screenshot_url' => $report->hasScreenshot() ? route('reports.screenshot', $report) : null,
                'order_url' => route('profile.orders.show', $report->order_id),
                'order_id' => $report->order_id,
                'history' => $history,
            ],
        ]);
    }

    /**
     * La capture, depuis le disque privé : l'acheteur, le vendeur concerné et un admin.
     */
    public function screenshot(KeyReport $report): StreamedResponse
    {
        Gate::authorize('viewScreenshot', $report);

        $disk = Storage::disk(KeyReport::DISK);

        abort_unless($report->hasScreenshot() && $disk->exists($report->screenshot_path), 404);

        return $disk->response($report->screenshot_path, null, [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ]);
    }

    private function ensureKeyBelongsTo(Order $order, GamesKeys $gameKey): void
    {
        abort_unless($order->gameKeys()->whereKey($gameKey->id)->exists(), 404);
    }

    private function refusalMessage(KeyReportService $reports, Order $order): string
    {
        if (! $order->isPaid()) {
            return 'Tu pourras signaler une clé une fois la commande payée.';
        }

        return sprintf(
            'Le délai de garantie de %d jours est dépassé : cette clé ne peut plus être signalée.',
            $reports->guaranteeDays(),
        );
    }

    private function authorLabel(string $role): string
    {
        return match ($role) {
            KeyReportMessage::BUYER => 'Toi',
            KeyReportMessage::SELLER => 'Le vendeur',
            default => 'ggdeals',
        };
    }
}
