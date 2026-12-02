<?php

namespace App\Models\Concerns;

use App\Casts\LocalDate;

/**
 * The four online_booking_* columns shared by users and locations
 * (docs/04-dostupnost.md → OnlineBookingGate).
 */
trait HasOnlineBookingSwitch
{
    public function initializeHasOnlineBookingSwitch(): void
    {
        // Mirror the DB default so a new model knows it (no phantom audit-log diffs).
        $this->attributes['online_booking_enabled'] ??= true;

        $this->mergeCasts([
            'online_booking_enabled' => 'boolean',
            'online_booking_paused_from' => LocalDate::class,
            'online_booking_paused_until' => LocalDate::class,
        ]);

        $this->mergeFillable([
            'online_booking_enabled',
            'online_booking_paused_from',
            'online_booking_paused_until',
            'online_booking_message',
        ]);
    }
}
