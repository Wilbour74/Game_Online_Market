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
use Illuminate\Support\Collection;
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
    /** Début du message laissé quand l'admin demande un remplacement. */
    private const REPLACEMENT_REQUEST = 'ggdeals demande au vendeur';

    public function __construct(private readonly StripePaymentService $stripe) {}

    /**
     * Le vendeur (ou l'admin pour le stock ggdeals) remplace le code de la clé.
     *
     * @throws ValidationException code vide ou déjà présent sur la plateforme
     * @throws DisputeRefused litige déjà traité
     */
    public function replace(KeyReport $report, string $code, string $role, ?User $actor): KeyReport
    {
        $this->assertUsableCode($code, $report->game_key_id);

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
     * Une seule demande par litige : sinon vendeur et admin pourraient se renvoyer
     * le litige (contestation, nouvelle demande, contestation...) sans fin. Après
     * une première demande, il reste à rembourser ou à rejeter.
     *
     * @throws DisputeRefused litige déjà traité, déjà redemandé, ou stock ggdeals (sans vendeur)
     */
    public function requestReplacement(KeyReport $report, ?string $note, User $admin): KeyReport
    {
        return DB::transaction(function () use ($report, $note, $admin): KeyReport {
            $locked = $this->lock($report);
            $this->ensureUnresolved($locked);

            if ($locked->seller_id === null) {
                throw new DisputeRefused('Cette clé est du stock ggdeals : remplace-la directement avec un nouveau code.');
            }

            $alreadyAsked = $locked->messages()
                ->where('author_role', KeyReportMessage::ADMIN)
                ->where('body', 'like', self::REPLACEMENT_REQUEST.'%')
                ->exists();

            if ($alreadyAsked) {
                throw new DisputeRefused('Un remplacement a déjà été demandé au vendeur pour ce litige : rembourse l’acheteur ou rejette le signalement.');
            }

            $locked->update([
                'status' => KeyReportStatus::OPEN,
                'respond_before' => now()->addHours(KeyReport::RESPOND_WITHIN_HOURS),
            ]);
            $this->note($locked, KeyReportMessage::ADMIN, $admin, sprintf(
                self::REPLACEMENT_REQUEST.' de remplacer la clé sous %d h, sinon l’acheteur est remboursé.%s',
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
     * L'admin peut rembourser avant les 72 h, même sans réponse du vendeur : c'est
     * voulu, l'arbitrage n'attend pas l'échéance.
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
     * @return bool true si cet appel a remboursé (false : rien à faire, ou ligne à 0 € simplement close)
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

            // Ligne à 0 € : rien à rembourser chez Stripe. On clôt le litige au lieu
            // de le laisser échouer à chaque passage horaire de la commande.
            if ($this->refundCents($locked) <= 0) {
                $this->close($locked, KeyReportStatus::REFUNDED);
                $this->note($locked, KeyReportMessage::SYSTEM, null, 'Sans réponse avant l’échéance, mais la ligne est à 0 € : rien à rembourser, le litige est clos.');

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
     * Montant remboursé d'un signalement, en centimes. Voir `refundCentsFor`.
     */
    public function refundCents(KeyReport $report): int
    {
        return $this->refundCentsFor([$report])[$report->id] ?? 0;
    }

    /**
     * Montants remboursés de plusieurs signalements, en centimes, par id de
     * signalement, en quatre requêtes au total (pas une par carte).
     *
     * Une ligne rembourse son `unit_price` plus sa part des frais de service
     * réellement payés (`orders.service_fee`), répartis au prorata des
     * `unit_price` des lignes de la commande, en centimes : le reste d'arrondi
     * va à la dernière ligne (ordre des lignes stable, par id). Les frais ne
     * dépendent donc pas de la config d'aujourd'hui. Le total remboursé d'une
     * commande ne dépasse jamais son total payé, déduction faite des lignes
     * déjà remboursées par d'autres signalements.
     *
     * @param  iterable<KeyReport>  $reports
     * @return array<int, int>
     */
    public function refundCentsFor(iterable $reports): array
    {
        $reports = collect($reports);
        $orderIds = $reports->pluck('order_id')->unique()->values()->all();

        if ($orderIds === []) {
            return [];
        }

        $fees = DB::table('orders')->whereIn('id', $orderIds)->pluck('service_fee', 'id');

        $linesByOrder = DB::table('products_orders')
            ->whereIn('order_id', $orderIds)
            ->orderBy('id')
            ->get(['order_id', 'game_key_id', 'unit_price'])
            ->groupBy('order_id');

        // Clés déjà remboursées, par commande (tous signalements confondus).
        $refundedKeys = DB::table('key_reports')
            ->whereIn('order_id', $orderIds)
            ->where('status', KeyReportStatus::REFUNDED->value)
            ->get(['order_id', 'game_key_id'])
            ->groupBy('order_id');

        $amounts = [];

        foreach ($reports->groupBy('order_id') as $orderId => $orderReports) {
            $lines = $this->lineAmounts(
                $linesByOrder->get($orderId, collect()),
                (int) round((float) ($fees[$orderId] ?? 0) * 100),
            );
            $paid = array_sum($lines);
            $refunded = $refundedKeys->get($orderId, collect())->pluck('game_key_id')->map(fn ($id): int => (int) $id)->unique()->all();

            foreach ($orderReports as $report) {
                // Seuls les remboursements des autres clés comptent : le sien est celui qu'on calcule.
                $others = array_sum(array_map(
                    fn (int $keyId): int => $keyId === (int) $report->game_key_id ? 0 : ($lines[$keyId] ?? 0),
                    $refunded,
                ));

                $amounts[$report->id] = max(0, min($lines[(int) $report->game_key_id] ?? 0, $paid - $others));
            }
        }

        return $amounts;
    }

    /**
     * Part de frais de service rendue aux acheteurs, en centimes, par commande
     * parmi `$orderIds` : pour chaque clé remboursée, ce que `lineAmounts`
     * rembourse au-delà de son prix (même répartition que `refundCentsFor`).
     *
     * @param  list<int>  $orderIds
     * @return array<int, int> order_id => centimes
     */
    public function refundedFeeCents(array $orderIds): array
    {
        if ($orderIds === []) {
            return [];
        }

        $refundedKeys = DB::table('key_reports')
            ->whereIn('order_id', $orderIds)
            ->where('status', KeyReportStatus::REFUNDED->value)
            ->get(['order_id', 'game_key_id'])
            ->groupBy('order_id');

        if ($refundedKeys->isEmpty()) {
            return [];
        }

        $fees = DB::table('orders')->whereIn('id', $refundedKeys->keys()->all())->pluck('service_fee', 'id');
        $linesByOrder = DB::table('products_orders')
            ->whereIn('order_id', $refundedKeys->keys()->all())
            ->orderBy('id')
            ->get(['order_id', 'game_key_id', 'unit_price'])
            ->groupBy('order_id');

        $result = [];

        foreach ($refundedKeys as $orderId => $keys) {
            $lines = $linesByOrder->get($orderId, collect());
            $amounts = $this->lineAmounts($lines, (int) round((float) ($fees[$orderId] ?? 0) * 100));
            $prices = $lines->mapWithKeys(fn (object $line): array => [
                (int) $line->game_key_id => (int) round((float) $line->unit_price * 100),
            ]);

            $result[(int) $orderId] = $keys->pluck('game_key_id')->map(fn ($id): int => (int) $id)->unique()
                ->sum(fn (int $keyId): int => ($amounts[$keyId] ?? 0) - ($prices[$keyId] ?? 0));
        }

        return $result;
    }

    /**
     * Centimes remboursables par clé d'une commande : prix payé + part des frais.
     *
     * @param  Collection<int, object>  $lines  lignes `products_orders`, dans l'ordre des id
     * @return array<int, int> game_key_id => centimes
     */
    private function lineAmounts(Collection $lines, int $feeCents): array
    {
        $prices = $lines->mapWithKeys(fn (object $line): array => [
            (int) $line->game_key_id => (int) round((float) $line->unit_price * 100),
        ])->all();

        $totalPrice = array_sum($prices);

        if ($feeCents <= 0 || $totalPrice <= 0) {
            return $prices;
        }

        $amounts = [];
        $given = 0;
        $last = array_key_last($prices);

        foreach ($prices as $keyId => $cents) {
            $share = $keyId === $last ? $feeCents - $given : (int) round($feeCents * $cents / $totalPrice);
            $given += $share;
            $amounts[$keyId] = $cents + $share;
        }

        return $amounts;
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

        // Risque connu : cet appel se fait dans la transaction qui verrouille le litige.
        // Si le commit échoue après un succès Stripe, l'argent est parti mais le litige
        // reste `open`. Le nouvel essai réutilise la même clé d'idempotence
        // (`key-report-refund-{id}`), que Stripe garde 24 h : il renvoie le même
        // remboursement au lieu d'en créer un second. Passé ce délai, un doublon
        // devient possible : à vérifier à la main dans le dashboard Stripe.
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
    private function assertUsableCode(string $code, int $gameKeyId): void
    {
        if (GamesKeys::normalizeCode($code) === '') {
            throw ValidationException::withMessages(['code' => 'Le code de la clé ne contient aucun caractère utile.']);
        }

        if (GamesKeys::codeExists($code)) {
            throw $this->duplicate();
        }

        // Un code déjà signalé sur cette clé n'est plus dans `game_key` : seul le
        // signalement en garde l'empreinte. Le reprendre bloquerait tout nouveau signalement.
        $alreadyReported = KeyReport::query()
            ->where('game_key_id', $gameKeyId)
            ->where('key_code_hash', GamesKeys::hashCode($code))
            ->exists();

        if ($alreadyReported) {
            throw ValidationException::withMessages([
                'code' => 'Ce code a déjà été signalé sur cette clé : saisis un code inédit.',
            ]);
        }
    }

    private function duplicate(): ValidationException
    {
        return ValidationException::withMessages([
            'code' => 'Ce code est déjà présent sur la plateforme : saisis un code inédit.',
        ]);
    }
}
