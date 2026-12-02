<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * Form date + time (wall clock, Europe/Zagreb) → an instant.
 * Accepts "Y-m-d" or "Y-m-d H:i:s" dates and "H:i" or "H:i:s" times.
 */
final class LocalDateTime
{
    public static function combine(string $date, string $time): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat(
            'Y-m-d H:i',
            substr(trim($date), 0, 10).' '.substr(trim($time), 0, 5),
            config('booking.timezone'),
        );
    }

    /** "Y-m-d" from a form date state. */
    public static function date(string $date): string
    {
        return substr(trim($date), 0, 10);
    }
}
