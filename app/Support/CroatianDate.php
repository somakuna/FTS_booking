<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Str;

/**
 * Croatian day names in the nominative ("subota"). Carbon's format
 * characters (`l`, `dddd`) use the form for a sentence ("u subotu"); its
 * `dayName` uses `weekdays_standalone` from the hr locale.
 */
final class CroatianDate
{
    /**
     * "Subota, 05.12.2026."
     */
    public static function dayAndDate(DateTimeInterface $date): string
    {
        return Str::ucfirst(self::dayName($date)).', '.$date->format('d.m.Y.');
    }

    /**
     * "subota"
     */
    public static function dayName(DateTimeInterface $date): string
    {
        return CarbonImmutable::instance($date)->locale('hr')->dayName;
    }
}
