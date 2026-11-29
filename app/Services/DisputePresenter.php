<?php

namespace App\Services;

use App\Models\KeyReport;
use App\Models\KeyReportMessage;

/**
 * Le litige tel que le voit l'acheteur, le vendeur ou l'admin : mêmes champs,
 * mais les auteurs de l'historique sont nommés de son point de vue.
 * Charger avant : `gameKey.game`, `seller`, `messages`.
 */
class DisputePresenter
{
    /** @var array<int, int> montants remboursés (centimes) par id de signalement, préchargés */
    private array $refunds = [];

    public function __construct(private readonly DisputeService $disputes) {}

    /**
     * Calcule d'un coup les montants remboursés de la page, pour que chaque
     * carte ne relance pas ses propres requêtes.
     *
     * @param  iterable<KeyReport>  $reports
     */
    public function preload(iterable $reports): void
    {
        $this->refunds = $this->disputes->refundCentsFor($reports) + $this->refunds;
    }

    /**
     * @return array<string, mixed>
     */
    public function card(KeyReport $report, string $viewer): array
    {
        return [
            'id' => $report->id,
            'game_name' => $report->gameKey->game->name,
            'game_image' => $report->gameKey->game->image,
            'launcher_label' => $report->gameKey->launcher->label(),
            'seller_name' => SellerLabel::for($report->seller),
            'is_stock' => $report->seller_id === null,
            'reason_label' => $report->reason->label(),
            'description' => $report->description,
            'status' => $report->status->value,
            'is_resolved' => $report->status->isResolved(),
            'created_at' => $report->created_at?->toIso8601String(),
            'respond_before' => $report->respond_before?->toIso8601String(),
            'resolved_at' => $report->resolved_at?->toIso8601String(),
            'screenshot_url' => $report->hasScreenshot() ? route('reports.screenshot', $report) : null,
            'order_id' => $report->order_id,
            'refund_amount' => ($this->refunds[$report->id] ?? $this->disputes->refundCents($report)) / 100,
            'stripe_refund_id' => $viewer === KeyReportMessage::ADMIN ? $report->stripe_refund_id : null,
            'history' => $this->history($report, $viewer),
        ];
    }

    /**
     * Le signalement de l'acheteur, puis chaque action, de la plus ancienne à la plus récente.
     *
     * @return list<array{id: string, author: string, role: string, body: string, created_at: ?string}>
     */
    public function history(KeyReport $report, string $viewer): array
    {
        return $report->messages
            ->map(fn (KeyReportMessage $message): array => [
                'id' => 'm'.$message->id,
                'author' => $this->author($message->author_role, $viewer),
                'role' => $message->author_role,
                'body' => $message->body,
                'created_at' => $message->created_at?->toIso8601String(),
            ])
            ->prepend([
                'id' => 'report',
                'author' => $this->author(KeyReportMessage::BUYER, $viewer),
                'role' => KeyReportMessage::BUYER,
                'body' => $report->description,
                'created_at' => $report->created_at?->toIso8601String(),
            ])
            ->values()
            ->all();
    }

    private function author(string $role, string $viewer): string
    {
        if ($role === $viewer) {
            return 'Toi';
        }

        return match ($role) {
            KeyReportMessage::BUYER => 'L’acheteur',
            KeyReportMessage::SELLER => 'Le vendeur',
            default => 'ggdeals',
        };
    }
}
