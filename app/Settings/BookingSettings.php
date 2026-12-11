<?php

namespace App\Settings;

use Spatie\LaravelSettings\Settings;

/**
 * Global booking rules and the global online-booking switch
 * (docs/04-dostupnost.md). Services may override the four policy values.
 */
class BookingSettings extends Settings
{
    public int $slot_step_minutes;

    public int $min_booking_notice_hours;

    public int $min_cancel_notice_hours;

    /** Patient confirms attendance online only from N hours before the start (0 = any time). */
    public int $confirm_window_hours;

    public int $max_booking_days;

    public int $verification_ttl_minutes;

    public bool $online_booking_enabled;

    /** Local date "Y-m-d" or null. */
    public ?string $online_booking_paused_from;

    /** Local date "Y-m-d" or null. */
    public ?string $online_booking_paused_until;

    public ?string $online_booking_message;

    /** Local time "H:i". */
    public string $daily_agenda_time;

    /** Only `least_busy` exists for now (docs/04-dostupnost.md). */
    public string $staff_assignment;

    public static function group(): string
    {
        return 'booking';
    }
}
