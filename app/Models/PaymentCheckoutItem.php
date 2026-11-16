<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentCheckoutItem extends Model
{
    protected $fillable = [
        'payment_checkout_id',
        'game_key_id',
        'unit_price',
    ];

    protected function casts(): array
    {
        return ['unit_price' => 'decimal:2'];
    }

    public function checkout(): BelongsTo
    {
        return $this->belongsTo(PaymentCheckout::class, 'payment_checkout_id');
    }

    public function gameKey(): BelongsTo
    {
        return $this->belongsTo(GamesKeys::class, 'game_key_id');
    }
}
