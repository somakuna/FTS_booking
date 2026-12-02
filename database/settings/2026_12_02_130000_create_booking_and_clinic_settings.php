<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->inGroup('booking', function ($group): void {
            $group->add('slot_step_minutes', 15);
            $group->add('min_booking_notice_hours', 24);
            $group->add('min_cancel_notice_hours', 24);
            $group->add('max_booking_days', 60);
            $group->add('verification_ttl_minutes', 60);
            $group->add('online_booking_enabled', true);
            $group->add('online_booking_paused_from', null);
            $group->add('online_booking_paused_until', null);
            $group->add('online_booking_message', null);
            $group->add('daily_agenda_time', '06:30');
            $group->add('staff_assignment', 'least_busy');
        });

        $this->migrator->inGroup('clinic', function ($group): void {
            $group->add('name', 'Farmakoterapijsko savjetovalište');
            $group->add('phone', null);
            $group->add('email', null);
            $group->add('website', null);
            $group->add('privacy_policy_url', null);
            $group->add('logo_path', null);
            $group->add('retention_years', 5);
        });
    }
};
