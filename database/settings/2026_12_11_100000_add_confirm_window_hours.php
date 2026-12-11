<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

/**
 * User request 11.12.2026.: the patient can confirm attendance via the mail
 * link only from N hours before the appointment (0 = any time). Default 48,
 * like the active "Podsjetnik 48 h", so the reminder arrives as it opens.
 */
return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->add('booking.confirm_window_hours', 48);
    }

    public function down(): void
    {
        $this->migrator->delete('booking.confirm_window_hours');
    }
};
