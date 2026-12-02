<?php

namespace Database\Factories;

use App\Models\Location;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Location>
 */
class LocationFactory extends Factory
{
    public function definition(): array
    {
        $city = fake()->unique()->city();

        return [
            'name' => 'Savjetovalište '.$city,
            'address' => fake()->streetAddress().', '.$city,
            'phone' => fake()->phoneNumber(),
            'color' => fake()->hexColor(),
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }
}
