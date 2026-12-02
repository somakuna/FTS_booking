<?php

namespace Database\Factories;

use App\Models\Patient;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Patient>
 */
class PatientFactory extends Factory
{
    public function definition(): array
    {
        return [
            'first_name' => fake()->firstName(),
            'last_name' => fake()->lastName(),
            'email' => fake()->unique()->safeEmail(),
            'phone' => '09'.fake()->numerify('#########'),
            'date_of_birth' => fake()->dateTimeBetween('-90 years', '-18 years')->format('Y-m-d'),
            'privacy_consent_at' => now(),
            'last_activity_at' => now(),
        ];
    }
}
