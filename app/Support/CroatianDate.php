<?php

namespace App\Support;

use DateTimeInterface;

/**
 * Croatian day names in the nominative (Carbon's translatedFormat('l')
 * picks a grammatical case from the surrounding format).
 */
final class CroatianDate
{
    private const DAYS = [1 => 'ponedjeljak', 'utorak', 'srijeda', 'četvrtak', 'petak', 'subota', 'nedjelja'];

    public static function dayName(DateTimeInterface $date): string
    {
        return self::DAYS[(int) $date->format('N')];
    }
}
