<?php

namespace Database\Factories;

use App\Enums\Weekday;
use App\Models\Location;
use App\Models\User;
use App\Models\WorkSchedule;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WorkSchedule>
 */
class WorkScheduleFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'location_id' => Location::factory(),
            'weekday' => Weekday::Monday,
            'starts_at' => '08:00',
            'ends_at' => '14:00',
        ];
    }
}
