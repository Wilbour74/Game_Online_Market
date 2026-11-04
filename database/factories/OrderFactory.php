<?php

namespace Database\Factories;

use App\Enums\StatusEnum;
use App\Models\Order;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Order>
 */
class OrderFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'total_price' => fake()->randomFloat(2, 5, 150),
            'status' => StatusEnum::AWAITING_PAYMENT,
            'paid_at' => null,
        ];
    }

    public function paid(?CarbonInterface $paidAt = null): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => StatusEnum::PAID,
            'paid_at' => $paidAt ?? now(),
        ]);
    }
}
