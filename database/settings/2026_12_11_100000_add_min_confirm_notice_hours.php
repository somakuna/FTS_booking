<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

/**
 * User request 11.12.2026.: the patient can confirm attendance via the
 * mail link only up to N hours before the appointment (0 = until the start).
 */
return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->add('booking.min_confirm_notice_hours', 0);
    }

    public function down(): void
    {
        $this->migrator->delete('booking.min_confirm_notice_hours');
    }
};
