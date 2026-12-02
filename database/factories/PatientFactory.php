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
        // PII is added in Faza 3 together with CipherSweet.
        return [
            'privacy_consent_at' => now(),
            'last_activity_at' => now(),
        ];
    }
}
