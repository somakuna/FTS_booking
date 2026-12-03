<?php

namespace Database\Factories;

use App\Enums\MailEvent;
use App\Models\EmailTemplate;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EmailTemplate>
 */
class EmailTemplateFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->words(3, true),
            'event' => MailEvent::Booked,
            'subject' => 'Termin {datum} u {vrijeme}',
            'body_markdown' => "Poštovani {ime},\n\nvaš termin je {datum} u {vrijeme}.",
            'is_active' => true,
        ];
    }
}
