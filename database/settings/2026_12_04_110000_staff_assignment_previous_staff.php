<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

/**
 * User request 03.12.2026.: online bookings go to the staff member the
 * patient already visited when free (StaffAssigner::PREVIOUS_STAFF).
 */
return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->update('booking.staff_assignment', fn () => 'previous_staff');
    }
};
