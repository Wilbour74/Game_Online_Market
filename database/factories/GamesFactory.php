<?php

namespace Database\Factories;

use App\Models\Games;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Games>
 */
class GamesFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'licence' => fake()->unique()->bothify('LIC-####'),
            'name' => fake()->unique()->sentence(3),
        ];
    }
}
