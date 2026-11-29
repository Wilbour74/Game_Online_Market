<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PaymentCheckout extends Model
{
    protected $fillable = [
        'user_id',
        'order_id',
        'stripe_session_id',
        'stripe_payment_intent_id',
        'total_price',
        'service_fee',
        'status',
        'expires_at',
        'withdrawal_waived_at',
        'withdrawal_waiver_version',
    ];

    protected function casts(): array
    {
        return [
            'total_price' => 'decimal:2',
            'service_fee' => 'decimal:2',
            'expires_at' => 'datetime',
            'withdrawal_waived_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(PaymentCheckoutItem::class);
    }
}
