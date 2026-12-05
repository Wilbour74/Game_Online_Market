<?php

namespace App\Services;

use App\Enums\KeyReportReason;
use App\Enums\KeyReportStatus;
use App\Models\GamesKeys;
use App\Models\KeyReport;
use App\Models\Order;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Qui peut signaler une clé, et jusqu'à quand. Le délai de garantie se compte
 * depuis le paiement (`GGDEALS_GUARANTEE_DAYS`).
 */
class KeyReportService
{
    /** Délai pour signaler le nouveau code après un remplacement, même garantie écoulée. */
    public const REPORT_AFTER_REPLACEMENT_HOURS = 72;

    public function guaranteeDays(): int
    {
        return max(1, (int) config('ggdeals.guarantee_days'));
    }

    /**
     * Fin du délai de garantie, ou null tant que la commande n'est pas payée.
     */
    public function deadline(Order $order): ?CarbonImmutable
    {
        if (! $order->isPaid() || $order->paid_at === null) {
            return null;
        }

        return CarbonImmutable::instance($order->paid_at)->addDays($this->guaranteeDays());
    }

    public function isWithinGuarantee(Order $order, ?GamesKeys $key = null): bool
    {
        $deadline = $this->deadline($order);

        if ($deadline === null) {
            return false;
        }

        if (now()->lte($deadline)) {
            return true;
        }

        // Après un remplacement, l'acheteur garde un délai pour tester le nouveau code.
        $reopened = $key === null ? null : $this->reopenedUntil($key);

        return $reopened !== null && now()->lte($reopened);
    }

    /**
     * Fin du délai rouvert par le dernier remplacement de la clé, s'il y en a un.
     */
    public function reopenedUntil(GamesKeys $key): ?CarbonImmutable
    {
        $resolvedAt = KeyReport::query()
            ->where('game_key_id', $key->id)
            ->where('status', KeyReportStatus::REPLACED)
            ->max('resolved_at');

        return $resolvedAt === null
            ? null
            : CarbonImmutable::parse($resolvedAt)->addHours(self::REPORT_AFTER_REPLACEMENT_HOURS);
    }

    /**
     * Peut-on encore signaler cette clé ? Même règle que `report`, sans exception :
     * elle pilote le bouton « Signaler un problème ».
     *
     * @param  bool|null  $alreadyReported  si l'appelant le sait déjà (liste préchargée)
     */
    public function canReport(Order $order, GamesKeys $key, ?bool $alreadyReported = null): bool
    {
        return $this->isWithinGuarantee($order, $key)
            && ! ($alreadyReported ?? $this->isReported($key));
    }

    /**
     * Crée le signalement d'une clé de la commande : une seule fois par clé,
     * garantie par l'unicité de la table, y compris sous requêtes simultanées.
     * Le statut de la clé ne change pas : `sold` reste `sold`.
     *
     * @throws ValidationException commande non payée, délai dépassé ou clé déjà signalée
     */
    public function report(Order $order, GamesKeys $key, KeyReportReason $reason, string $description, ?UploadedFile $screenshot): KeyReport
    {
        $this->ensureCanReport($order, $key);

        $path = $screenshot?->store('', KeyReport::DISK);

        try {
            return KeyReport::query()->create([
                'order_id' => $order->id,
                'game_key_id' => $key->id,
                'key_code_hash' => $key->code_hash,
                'buyer_id' => $order->user_id,
                // Null pour le stock ggdeals : un admin répond.
                'seller_id' => $key->user_id,
                'reason' => $reason,
                'description' => $description,
                'screenshot_path' => $path ?: null,
                'status' => KeyReportStatus::OPEN,
                'respond_before' => now()->addHours(KeyReport::RESPOND_WITHIN_HOURS),
            ]);
        } catch (UniqueConstraintViolationException) {
            $this->forget($path);

            throw $this->refusal('Cette clé a déjà été signalée.');
        } catch (Throwable $exception) {
            $this->forget($path);

            throw $exception;
        }
    }

    /**
     * @throws ValidationException
     */
    public function ensureCanReport(Order $order, GamesKeys $key): void
    {
        if (! $order->isPaid()) {
            throw $this->refusal('Tu pourras signaler une clé une fois la commande payée.');
        }

        if (! $this->isWithinGuarantee($order, $key)) {
            throw $this->refusal(sprintf(
                'Le délai de garantie de %d jours est dépassé depuis le %s : cette clé ne peut plus être signalée.',
                $this->guaranteeDays(),
                $this->deadline($order)->locale('fr')->isoFormat('D MMMM YYYY'),
            ));
        }

        if ($this->isReported($key)) {
            throw $this->refusal('Cette clé a déjà été signalée.');
        }
    }

    /**
     * Le code actuel de la clé a-t-il déjà été signalé ? Un remplacement change
     * le code : la clé peut alors être signalée de nouveau.
     */
    public function isReported(GamesKeys $key): bool
    {
        return KeyReport::query()
            ->where('game_key_id', $key->id)
            ->where('key_code_hash', $key->code_hash)
            ->exists();
    }

    private function refusal(string $message): ValidationException
    {
        return ValidationException::withMessages(['report' => $message]);
    }

    private function forget(?string $path): void
    {
        if ($path) {
            Storage::disk(KeyReport::DISK)->delete($path);
        }
    }
}
