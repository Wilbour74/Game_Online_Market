<?php

namespace Database\Factories;

use App\Enums\GameKeyStatus;
use App\Enums\Launcher;
use App\Models\Games;
use App\Models\GamesKeys;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<GamesKeys>
 */
class GamesKeysFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'game_id' => Games::factory(),
            'user_id' => null,
            'launcher' => Launcher::STEAM,
            'code' => Str::upper(Str::random(32)),
            'status' => GameKeyStatus::AVAILABLE,
            'price' => fake()->randomFloat(2, 5, 70),
            'promotion' => null,
        ];
    }

    public function forSeller(User $seller): static
    {
        return $this->state(fn (array $attributes) => ['user_id' => $seller->id]);
    }

    public function onLauncher(Launcher $launcher): static
    {
        return $this->state(fn (array $attributes) => ['launcher' => $launcher]);
    }

    public function reserved(): static
    {
        return $this->state(fn (array $attributes) => ['status' => GameKeyStatus::RESERVED]);
    }

    public function sold(): static
    {
        return $this->state(fn (array $attributes) => ['status' => GameKeyStatus::SOLD]);
    }
}
