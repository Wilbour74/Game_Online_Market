<?php

namespace App\Services;

use App\Enums\KeyReportStatus;
use App\Exceptions\DisputeRefused;
use App\Models\GamesKeys;
use App\Models\KeyReport;
use App\Models\KeyReportMessage;
use App\Models\PaymentCheckout;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Stripe\Exception\ApiErrorException;

/**
 * Traitement d'un signalement : remplacement, remboursement Stripe, contestation,
 * rejet. Chaque action verrouille la ligne du litige, ne traite qu'un litige
 * encore en cours et ajoute un message daté à son historique.
 */
class DisputeService
{
    public function __construct(private readonly StripePaymentService $stripe) {}

    /**
     * Le vendeur (ou l'admin pour le stock ggdeals) remplace le code de la clé.
     *
     * @throws ValidationException code vide ou déjà présent sur la plateforme
     * @throws DisputeRefused litige déjà traité
     */
    public function replace(KeyReport $report, string $code, string $role, ?User $actor): KeyReport
    {
        $this->assertUsableCode($code);

        try {
            return DB::transaction(function () use ($report, $code, $role, $actor): KeyReport {
                $locked = $this->lock($report);
                $this->ensureUnresolved($locked);

                $key = GamesKeys::query()->lockForUpdate()->findOrFail($locked->game_key_id);
                $key->code = $code;
                $key->save();

                $this->close($locked, KeyReportStatus::REPLACED);
                $this->note($locked, $role, $actor, sprintf(
                    'Clé remplacée : le nouveau code est disponible dans la commande #%d.',
                    $locked->order_id,
                ));

                return $locked;
            });
        } catch (UniqueConstraintViolationException) {
            // Deux dépôts simultanés du même code : l'index unique tranche.
            throw $this->duplicate();
        }
    }

    /**
     * Le vendeur conteste : le litige part en arbitrage admin.
     *
     * @throws DisputeRefused litige déjà traité
     */
    public function contest(KeyReport $report, string $message, ?User $actor): KeyReport
    {
        return DB::transaction(function () use ($report, $message, $actor): KeyReport {
            $locked = $this->lock($report);

            if ($locked->status !== KeyReportStatus::OPEN) {
                throw new DisputeRefused('Ce litige n’attend plus de réponse du vendeur.');
            }

            $locked->update(['status' => KeyReportStatus::SELLER_REPLIED]);
            $this->note($locked, KeyReportMessage::SELLER, $actor, 'Le vendeur conteste le signalement : '.$message);

            return $locked;
        });
    }

    /**
     * L'admin rejette le signalement, avec un motif visible de l'acheteur et du vendeur.
     *
     * @throws DisputeRefused litige déjà traité
     */
    public function reject(KeyReport $report, string $reason, User $admin): KeyReport
    {
        return DB::transaction(function () use ($report, $reason, $admin): KeyReport {
            $locked = $this->lock($report);
            $this->ensureUnresolved($locked);

            $this->close($locked, KeyReportStatus::REJECTED);
            $this->note($locked, KeyReportMessage::ADMIN, $admin, 'Signalement rejeté : '.$reason);

            return $locked;
        });
    }

    /**
     * L'admin demande au vendeur de remplacer la clé : le litige repasse à
     * `open` avec un nouveau délai de 72 h, au bout duquel il est remboursé.
     *
     * @throws DisputeRefused litige déjà traité, ou stock ggdeals (sans vendeur)
     */
    public function requestReplacement(KeyReport $report, ?string $note, User $admin): KeyReport
    {
        return DB::transaction(function () use ($report, $note, $admin): KeyReport {
            $locked = $this->lock($report);
            $this->ensureUnresolved($locked);

            if ($locked->seller_id === null) {
                throw new DisputeRefused('Cette clé est du stock ggdeals : remplace-la directement avec un nouveau code.');
            }

            $locked->update([
                'status' => KeyReportStatus::OPEN,
                'respond_before' => now()->addHours(KeyReport::RESPOND_WITHIN_HOURS),
            ]);
            $this->note($locked, KeyReportMessage::ADMIN, $admin, sprintf(
                'ggdeals demande au vendeur de remplacer la clé sous %d h, sinon l’acheteur est remboursé.%s',
                KeyReport::RESPOND_WITHIN_HOURS,
                $note !== null && $note !== '' ? ' '.$note : '',
            ));

            return $locked;
        });
    }

    /**
     * Rembourse l'acheteur de la ligne, une seule fois : le litige est verrouillé
     * le temps de l'appel Stripe, et un `stripe_refund_id` déjà présent ferme
     * simplement le litige sans second remboursement.
     *
     * @return bool true si cet appel a remboursé, false s'il l'était déjà
     *
     * @throws DisputeRefused Stripe absent ou en erreur, ou litige tranché autrement
     */
    public function refund(KeyReport $report, string $role, ?User $actor): bool
    {
        return DB::transaction(function () use ($report, $role, $actor): bool {
            $locked = $this->lock($report);

            if ($this->alreadyRefunded($locked)) {
                return false;
            }

            $this->ensureUnresolved($locked);
            $this->refundLocked($locked, $role, $actor, 'Remboursement effectué : %s sont retournés à l’acheteur.');

            return true;
        });
    }

    /**
     * Remboursement automatique d'un litige resté `open` après son échéance. Les
     * conditions sont relues sous verrou : une réponse arrivée entre-temps gagne.
     *
     * @return bool true si cet appel a remboursé
     *
     * @throws DisputeRefused Stripe absent ou en erreur
     */
    public function refundIfExpired(int $reportId): bool
    {
        return DB::transaction(function () use ($reportId): bool {
            $locked = KeyReport::query()->lockForUpdate()->find($reportId);

            if ($locked === null
                || $locked->status !== KeyReportStatus::OPEN
                || $locked->respond_before->isFuture()) {
                return false;
            }

            $this->refundLocked(
                $locked,
                KeyReportMessage::SYSTEM,
                null,
                'Sans réponse avant l’échéance, le litige est remboursé automatiquement : %s sont retournés à l’acheteur.',
            );

            return true;
        });
    }

    /**
     * Montant remboursé : le prix payé de la ligne (`unit_price`), plus la part
     * des frais de service de la commande qui revient à cette clé (frais calculés
     * clé par clé, jamais au-delà des frais réellement payés sur la commande).
     */
    public function refundCents(KeyReport $report): int
    {
        $line = DB::table('products_orders')
            ->where('order_id', $report->order_id)
            ->where('game_key_id', $report->game_key_id)
            ->first();

        if ($line === null) {
            return 0;
        }

        $amount = (float) $line->unit_price;

        $orderFee = (float) DB::table('orders')->where('id', $report->order_id)->value('service_fee');

        if ($orderFee > 0) {
            $amount += min(ServiceFee::for((float) $line->unit_price), $orderFee);
        }

        return (int) round($amount * 100);
    }

    public function stripeIsConfigured(): bool
    {
        return $this->stripe->isConfigured();
    }

    private function refundLocked(KeyReport $locked, string $role, ?User $actor, string $format): void
    {
        $refundId = $this->createStripeRefund($locked);
        $cents = $this->refundCents($locked);

        $locked->stripe_refund_id = $refundId;
        $this->close($locked, KeyReportStatus::REFUNDED);
        $this->note($locked, $role, $actor, sprintf($format, number_format($cents / 100, 2, ',', ' ').' €'));
    }

    private function createStripeRefund(KeyReport $report): string
    {
        if (! $this->stripe->isConfigured()) {
            throw new DisputeRefused('Stripe n’est pas configuré : le remboursement est impossible et le litige reste en cours.');
        }

        $cents = $this->refundCents($report);

        if ($cents <= 0) {
            throw new DisputeRefused('Aucun montant à rembourser pour cette ligne de commande.');
        }

        $paymentIntent = PaymentCheckout::query()
            ->where('order_id', $report->order_id)
            ->whereNotNull('stripe_payment_intent_id')
            ->value('stripe_payment_intent_id');

        if ($paymentIntent === null) {
            throw new DisputeRefused('Aucun paiement Stripe retrouvé pour cette commande : le litige reste en cours.');
        }

        try {
            return $this->stripe->refund($paymentIntent, $cents, 'key-report-refund-'.$report->id);
        } catch (ApiErrorException $exception) {
            throw new DisputeRefused('Stripe a refusé le remboursement : '.$exception->getMessage());
        }
    }

    private function alreadyRefunded(KeyReport $locked): bool
    {
        if ($locked->status === KeyReportStatus::REFUNDED) {
            return true;
        }

        if ($locked->stripe_refund_id === null) {
            return false;
        }

        // Remboursé chez Stripe, statut pas encore à jour : on le termine sans rembourser deux fois.
        $this->close($locked, KeyReportStatus::REFUNDED);

        return true;
    }

    private function lock(KeyReport $report): KeyReport
    {
        return KeyReport::query()->lockForUpdate()->findOrFail($report->id);
    }

    private function ensureUnresolved(KeyReport $locked): void
    {
        if ($locked->status->isResolved()) {
            throw new DisputeRefused(sprintf('Ce litige est déjà traité : %s.', mb_strtolower($locked->status->label())));
        }
    }

    private function close(KeyReport $locked, KeyReportStatus $status): void
    {
        $locked->status = $status;
        $locked->resolved_at = now();
        $locked->save();
    }

    private function note(KeyReport $report, string $role, ?User $actor, string $body): void
    {
        KeyReportMessage::query()->create([
            'key_report_id' => $report->id,
            'author_id' => $actor?->id,
            'author_role' => $role,
            'body' => $body,
        ]);
    }

    /**
     * @throws ValidationException
     */
    private function assertUsableCode(string $code): void
    {
        if (GamesKeys::normalizeCode($code) === '') {
            throw ValidationException::withMessages(['code' => 'Le code de la clé ne contient aucun caractère utile.']);
        }

        if (GamesKeys::codeExists($code)) {
            throw $this->duplicate();
        }
    }

    private function duplicate(): ValidationException
    {
        return ValidationException::withMessages([
            'code' => 'Ce code est déjà présent sur la plateforme : saisis un code inédit.',
        ]);
    }
}
