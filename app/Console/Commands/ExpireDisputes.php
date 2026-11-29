<?php

namespace App\Console\Commands;

use App\Enums\KeyReportStatus;
use App\Exceptions\DisputeRefused;
use App\Models\KeyReport;
use App\Services\DisputeService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

#[Signature('disputes:expire')]
#[Description('Rembourse les signalements restés sans réponse après leur échéance de 72 h')]
class ExpireDisputes extends Command
{
    public function handle(DisputeService $disputes): int
    {
        $reportIds = KeyReport::query()
            ->where('status', KeyReportStatus::OPEN)
            ->where('respond_before', '<=', now())
            ->orderBy('id')
            ->pluck('id');

        $refunded = 0;
        $failed = 0;

        foreach ($reportIds as $reportId) {
            try {
                $refunded += $disputes->refundIfExpired((int) $reportId) ? 1 : 0;
            } catch (DisputeRefused $refusal) {
                // Le litige reste `open` : la commande horaire suivante réessaie.
                $failed++;
                $this->warn("Litige #{$reportId} non remboursé : {$refusal->getMessage()}");
            } catch (Throwable $exception) {
                // Erreur imprévue sur une ligne : on la signale et on passe aux suivantes.
                report($exception);
                $failed++;
                $this->error("Litige #{$reportId} en erreur : {$exception->getMessage()}");
            }
        }

        $this->info("{$refunded} litige(s) remboursé(s).");

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
