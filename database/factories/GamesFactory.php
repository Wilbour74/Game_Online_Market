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
            'platforms' => fake()->randomElements(['PC', 'PlayStation 5', 'Xbox Series X|S', 'Nintendo Switch'], rand(1, 3)),
        ];
    }
}
