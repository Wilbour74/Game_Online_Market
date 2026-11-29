<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Message daté de l'historique d'un signalement, visible de l'acheteur et du vendeur.
 */
class KeyReportMessage extends Model
{
    public const BUYER = 'buyer';

    public const SELLER = 'seller';

    public const ADMIN = 'admin';

    public const SYSTEM = 'system';

    protected $fillable = ['key_report_id', 'author_id', 'author_role', 'body'];

    public function report(): BelongsTo
    {
        return $this->belongsTo(KeyReport::class, 'key_report_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }
}
