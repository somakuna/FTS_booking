<?php

namespace Database\Factories;

use App\Models\Service;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Service>
 */
class ServiceFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->randomElement([
                'Pregled terapije',
                'Prvi razgovor',
                'Kontrolni pregled',
                'Savjetovanje o lijekovima',
                'Revizija polifarmacije',
            ]).' '.fake()->unique()->numberBetween(1, 9999),
            'description' => fake()->sentence(),
            'duration_minutes' => 30,
            'color' => fake()->hexColor(),
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }

    /** Active, not on the public page. */
    public function staffOnly(): static
    {
        return $this->state(fn () => ['online_booking_enabled' => false]);
    }
}
