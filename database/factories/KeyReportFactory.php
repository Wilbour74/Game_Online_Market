<?php

namespace Database\Factories;

use App\Enums\KeyReportReason;
use App\Enums\KeyReportStatus;
use App\Models\GamesKeys;
use App\Models\KeyReport;
use App\Models\Order;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<KeyReport>
 */
class KeyReportFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'order_id' => Order::factory()->paid(),
            'game_key_id' => GamesKeys::factory()->sold(),
            'buyer_id' => User::factory(),
            'seller_id' => null,
            'reason' => KeyReportReason::INVALID,
            'description' => fake()->sentence(),
            'screenshot_path' => null,
            'status' => KeyReportStatus::OPEN,
            'respond_before' => now()->addHours(KeyReport::RESPOND_WITHIN_HOURS),
        ];
    }

    public function withStatus(KeyReportStatus $status): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => $status,
            'resolved_at' => $status->isResolved() ? now() : null,
        ]);
    }
}
