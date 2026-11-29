<?php

namespace Database\Factories;

use App\Enums\SellerStatus;
use App\Enums\UserRole;
use App\Models\SellerProfile;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'firstname' => fake()->firstName(),
            'lastname' => fake()->lastName(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'role' => UserRole::USER,
            'remember_token' => Str::random(10),
        ];
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    /** Vendeur approuvé, avec un profil complet de particulier. */
    public function seller(): static
    {
        return $this->sellerWithoutProfile()
            ->has(SellerProfile::factory(), 'sellerProfile');
    }

    public function professionalSeller(): static
    {
        return $this->sellerWithoutProfile()
            ->has(SellerProfile::factory()->professional(), 'sellerProfile');
    }

    /** Vendeur approuvé avant l'inscription vérifiée : aucun profil. */
    public function sellerWithoutProfile(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => UserRole::SELLER,
            'seller_status' => SellerStatus::APPROVED,
        ]);
    }

    /** Demande envoyée, avec un dossier complet. */
    public function pendingSeller(): static
    {
        return $this->state(fn (array $attributes) => [
            'seller_status' => SellerStatus::PENDING,
            'seller_requested_at' => now(),
        ])->has(SellerProfile::factory(), 'sellerProfile');
    }

    public function admin(): static
    {
        return $this->state(fn (array $attributes) => ['role' => UserRole::ADMIN]);
    }

    public function suspended(): static
    {
        return $this->state(fn (array $attributes) => ['suspended_at' => now()]);
    }
}
