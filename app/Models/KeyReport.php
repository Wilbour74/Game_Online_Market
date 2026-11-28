<?php

namespace App\Models;

use App\Enums\KeyReportReason;
use App\Enums\KeyReportStatus;
use Database\Factories\KeyReportFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Signalement d'une clé par son acheteur, dans le délai de garantie.
 */
class KeyReport extends Model
{
    /** @use HasFactory<KeyReportFactory> */
    use HasFactory;

    public const DESCRIPTION_MAX = 1000;

    public const SCREENSHOT_MAX_KB = 2048;

    /** Disque privé des captures : hors du dossier public. */
    public const DISK = 'key_reports';

    /** Délai laissé au vendeur pour répondre. */
    public const RESPOND_WITHIN_HOURS = 72;

    protected $fillable = [
        'order_id',
        'game_key_id',
        'buyer_id',
        'seller_id',
        'reason',
        'description',
        'screenshot_path',
        'status',
        'respond_before',
        'resolved_at',
        'stripe_refund_id',
    ];

    protected function casts(): array
    {
        return [
            'reason' => KeyReportReason::class,
            'status' => KeyReportStatus::class,
            'respond_before' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }

    /**
     * Litiges en cours (`open`, `seller_replied`) : seule définition du
     * « signalement ouvert », pour les ventes comptées et les gains bloqués.
     *
     * @param  Builder<KeyReport>  $query
     */
    public function scopeUnresolved(Builder $query): void
    {
        $query->whereIn($query->qualifyColumn('status'), array_map(
            fn (KeyReportStatus $status): string => $status->value,
            KeyReportStatus::unresolved(),
        ));
    }

    public function hasScreenshot(): bool
    {
        return $this->screenshot_path !== null;
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function gameKey(): BelongsTo
    {
        return $this->belongsTo(GamesKeys::class, 'game_key_id');
    }

    public function buyer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'buyer_id');
    }

    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seller_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(KeyReportMessage::class)->orderBy('created_at')->orderBy('id');
    }
}
