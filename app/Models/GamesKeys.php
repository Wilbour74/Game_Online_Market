<?php

namespace App\Models;

use App\Enums\StatusEnum;
use Database\Factories\GamesKeysFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class GamesKeys extends Model
{
    /** @use HasFactory<GamesKeysFactory> */
    use HasFactory;

    protected $table = 'game_key';

    protected $fillable = [
        'code',
        'status',
        'user_id',
        'game_id',
        'promotion',
        'price',
    ];

    protected function casts(): array
    {
        return [
            'status' => StatusEnum::class,
            'promotion' => 'integer',
            'price' => 'decimal:2',
        ];
    }

    public function game(): BelongsTo
    {
        return $this->belongsTo(Games::class, 'game_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function orders(): BelongsToMany
    {
        return $this->belongsToMany(Order::class, 'products_orders', 'game_key_id', 'order_id');
    }
}
