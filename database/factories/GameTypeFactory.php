<?php

namespace Database\Factories;

use App\Models\GameType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<GameType>
 */
class GameTypeFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->randomElement(['Action', 'Adventure', 'RPG', 'Sport', 'Simulation', 'Strategy']);

        return [
            'name' => $name,
            'slug' => str($name)->slug()->toString(),
        ];
    }
}
