<?php

namespace App\Services;

use App\Enums\KeyReportStatus;
use App\Enums\StatusEnum;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Gains d'un vendeur, répartis entre « bloqué » et « disponible ». Les montants
 * sont des `unit_price` : les frais de service de l'acheteur n'y entrent pas.
 *
 * - bloqué : vente payée depuis moins de `ggdeals.guarantee_days` jours, ou
 *   dont le signalement est encore en cours ;
 * - disponible : vente plus ancienne, sans litige en cours ;
 * - une clé remboursée (signalement `refunded`) sort des deux soldes.
 *
 * Pas de virement : ce service ne fait que calculer.
 */
class SellerBalance
{
    /**
     * Une seule requête. Une clé peut avoir plusieurs signalements (un par code :
     * remplacée, puis re-signalée) : pas de jointure, qui doublerait les lignes,
     * mais des `EXISTS` corrélés sur la clé.
     *
     * @return array{available: float, blocked: float, next_unlock_at: ?string, guarantee_days: int}
     */
    public function forSeller(User $seller): array
    {
        $days = max(0, (int) config('ggdeals.guarantee_days'));
        $cutoff = CarbonImmutable::now()->subDays($days);

        $unresolved = array_map(fn (KeyReportStatus $status): string => $status->value, KeyReportStatus::unresolved());
        $marks = implode(', ', array_fill(0, count($unresolved), '?'));

        // Vente encore dans le délai de garantie.
        $recent = 'orders.paid_at > ?';
        // Au moins un signalement en cours sur la clé,
        // ou une clé remplacée depuis peu, que l'acheteur peut encore signaler
        // (KeyReportService::REPORT_AFTER_REPLACEMENT_HOURS).
        $reopenedSince = CarbonImmutable::now()->subHours(KeyReportService::REPORT_AFTER_REPLACEMENT_HOURS);
        $disputed = "(EXISTS (SELECT 1 FROM key_reports AS open_reports WHERE open_reports.game_key_id = products_orders.game_key_id AND open_reports.status IN ({$marks}))"
            ." OR EXISTS (SELECT 1 FROM key_reports AS replaced_reports WHERE replaced_reports.game_key_id = products_orders.game_key_id AND replaced_reports.status = ? AND replaced_reports.resolved_at > ?))";
        $disputedBindings = [...$unresolved, KeyReportStatus::REPLACED->value, $reopenedSince];

        $totals = DB::table('products_orders')
            ->join('orders', 'orders.id', '=', 'products_orders.order_id')
            ->join('game_key', 'game_key.id', '=', 'products_orders.game_key_id')
            ->where('game_key.user_id', $seller->id)
            ->where('orders.status', StatusEnum::PAID->value)
            // Une clé dont un signalement a été remboursé sort des deux soldes.
            ->whereNotExists(fn ($query) => $query
                ->select(DB::raw(1))
                ->from('key_reports as refunded_reports')
                ->whereColumn('refunded_reports.game_key_id', 'products_orders.game_key_id')
                ->where('refunded_reports.status', KeyReportStatus::REFUNDED->value))
            ->selectRaw(
                "COALESCE(SUM(CASE WHEN {$recent} OR {$disputed} THEN products_orders.unit_price ELSE 0 END), 0) as blocked",
                [$cutoff, ...$disputedBindings],
            )
            ->selectRaw(
                "COALESCE(SUM(CASE WHEN {$recent} OR {$disputed} THEN 0 ELSE products_orders.unit_price END), 0) as available",
                [$cutoff, ...$disputedBindings],
            )
            // Un litige en cours n'a pas de date : seul le délai se débloque tout seul.
            ->selectRaw(
                "MIN(CASE WHEN {$recent} AND NOT {$disputed} THEN orders.paid_at END) as oldest_blocked",
                [$cutoff, ...$disputedBindings],
            )
            ->first();

        $oldest = $totals->oldest_blocked;

        return [
            'available' => round((float) $totals->available, 2),
            'blocked' => round((float) $totals->blocked, 2),
            'next_unlock_at' => $oldest === null ? null : CarbonImmutable::parse($oldest)->addDays($days)->toIso8601String(),
            'guarantee_days' => $days,
        ];
    }
}
