<?php

namespace Database\Factories;

use App\Enums\ExceptionSource;
use App\Enums\ExceptionType;
use App\Models\Location;
use App\Models\ScheduleException;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ScheduleException>
 */
class ScheduleExceptionFactory extends Factory
{
    public function definition(): array
    {
        $date = fake()->dateTimeBetween('+1 week', '+2 months')->format('Y-m-d');

        return [
            'type' => ExceptionType::Closed,
            'date_from' => $date,
            'date_until' => fn (array $attributes) => $attributes['date_from'],
            'reason' => 'Godišnji odmor',
            'source' => ExceptionSource::Manual,
        ];
    }

    public function extraOpen(): static
    {
        return $this->state(fn () => [
            'type' => ExceptionType::ExtraOpen,
            'user_id' => User::factory(),
            'location_id' => Location::factory(),
            'time_from' => '15:00',
            'time_until' => '18:00',
            'reason' => 'Dodatni termini',
        ]);
    }

    public function holiday(): static
    {
        return $this->state(fn () => [
            'source' => ExceptionSource::Holiday,
            'reason' => 'Blagdan',
        ]);
    }
}
