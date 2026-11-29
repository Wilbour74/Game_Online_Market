<?php

namespace App\Policies;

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
}
