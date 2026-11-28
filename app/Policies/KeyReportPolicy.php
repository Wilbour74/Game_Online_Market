<?php

namespace App\Policies;

use App\Enums\KeyReportStatus;
use App\Enums\KeyReportStatus;
use App\Models\KeyReport;
use App\Models\User;

class KeyReportPolicy
{
    /**
     * Le suivi d'un signalement : son acheteur.
     */
    public function view(User $user, KeyReport $report): bool
    {
        return $report->buyer_id === $user->id;
    }

    /**
     * La capture : l'acheteur, le vendeur concerné et un admin.
     */
    public function viewScreenshot(User $user, KeyReport $report): bool
    {
        return $report->buyer_id === $user->id
            || ($report->seller_id !== null && $report->seller_id === $user->id)
            || $user->isAdmin();
    }

    /**
     * Répondre à un litige : le vendeur concerné, tant qu'il est `open`. Pour le
     * stock ggdeals (sans vendeur), seul l'arbitrage admin répond.
     */
    public function respond(User $user, KeyReport $report): bool
    {
        return $report->seller_id !== null
            && $report->seller_id === $user->id
            && $report->status === KeyReportStatus::OPEN;
    }

    /**
     * Arbitrer un litige encore en cours : les admins.
     */
    public function arbitrate(User $user, KeyReport $report): bool
    {
        return $user->isAdmin() && ! $report->status->isResolved();
    }

    /**
     * La liste d'arbitrage des litiges.
     */
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    /**
     * Répondre à un litige : le vendeur concerné, tant qu'il est `open`. Pour le
     * stock ggdeals (sans vendeur), seul l'arbitrage admin répond.
     */
    public function respond(User $user, KeyReport $report): bool
    {
        return $report->seller_id !== null
            && $report->seller_id === $user->id
            && $report->status === KeyReportStatus::OPEN;
    }

    /**
     * Arbitrer un litige encore en cours : les admins.
     */
    public function arbitrate(User $user, KeyReport $report): bool
    {
        return $user->isAdmin() && ! $report->status->isResolved();
    }
}
