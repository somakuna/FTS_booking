<?php

namespace Database\Factories;

use App\Enums\FieldType;
use App\Models\BookingField;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BookingField>
 */
class BookingFieldFactory extends Factory
{
    public function definition(): array
    {
        return [
            'label' => 'Koje lijekove uzimate?',
            'type' => FieldType::Textarea,
            'is_required' => false,
            'applies_to_all_services' => true,
            'is_active' => true,
        ];
    }
}
