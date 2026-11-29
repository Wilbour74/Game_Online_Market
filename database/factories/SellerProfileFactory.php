<?php

namespace Database\Factories;

use App\Enums\SellerType;
use App\Models\SellerProfile;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Profil complet d'un particulier par défaut. Les valeurs sont fictives : le
 * SIREN et l'IBAN passent les contrôles de validité.
 *
 * @extends Factory<SellerProfile>
 */
class SellerProfileFactory extends Factory
{
    public const SIREN = '732829320';

    public const IBAN = 'FR1420041010050500013M02606';

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'type' => SellerType::INDIVIDUAL,
            'firstname' => fake()->firstName(),
            'lastname' => fake()->lastName(),
            'birth_date' => fake()->dateTimeBetween('-60 years', '-20 years')->format('Y-m-d'),
            'address_line' => '12 rue des Lilas',
            'postal_code' => '75011',
            'city' => 'Paris',
            'phone' => '0612345678',
            'pseudo' => 'vendeur'.fake()->unique()->numerify('######'),
            'identity_document_path' => 'test-identity-'.fake()->unique()->numerify('######').'.pdf',
            'iban' => self::IBAN,
            'commitments_accepted_at' => now(),
        ];
    }

    public function professional(): static
    {
        return $this->state(fn (): array => [
            'type' => SellerType::PROFESSIONAL,
            'pseudo' => null,
            'company_name' => fake()->company(),
            'siren' => self::SIREN,
            'contact_email' => fake()->unique()->companyEmail(),
        ]);
    }

    /** Brouillon : seul le type de compte est choisi. */
    public function draft(): static
    {
        return $this->state(fn (): array => [
            'firstname' => null,
            'lastname' => null,
            'birth_date' => null,
            'address_line' => null,
            'postal_code' => null,
            'city' => null,
            'phone' => null,
            'pseudo' => null,
            'identity_document_path' => null,
            'iban' => null,
            'commitments_accepted_at' => null,
        ]);
    }
}
