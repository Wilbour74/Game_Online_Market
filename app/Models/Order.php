<?php

namespace App\Models;

use App\Enums\StatusEnum;
use Database\Factories\OrderFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Order extends Model
{
    /** @use HasFactory<OrderFactory> */
    use HasFactory;

    protected $fillable = ['user_id', 'total_price', 'service_fee', 'status', 'paid_at', 'expires_at', 'withdrawal_waived_at', 'withdrawal_waiver_version'];

    protected function casts(): array
    {
        return [
            'total_price' => 'decimal:2',
            'service_fee' => 'decimal:2',
            'status' => StatusEnum::class,
            'paid_at' => 'datetime',
            'expires_at' => 'datetime',
            'withdrawal_waived_at' => 'datetime',
        ];
    }

    public function isPaid(): bool
    {
        return $this->status === StatusEnum::PAID;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function ratings(): HasMany
    {
        return $this->hasMany(SellerRating::class);
    }

    public function keyReports(): HasMany
    {
        return $this->hasMany(KeyReport::class);
    }

    public function gameKeys(): BelongsToMany
    {
        return $this->belongsToMany(GamesKeys::class, 'products_orders', 'order_id', 'game_key_id')
            ->withPivot('id', 'unit_price');
    }
}
