<?php

namespace App\Filament\Forms;

use App\Casts\LocalTime;
use Filament\Forms\Components\Select;
use InvalidArgumentException;

/**
 * Time of day as a searchable list ("08:00", "08:05", …) instead of the
 * hour/minute spinner: one click with the mouse, or type "14:3" to filter
 * (user request 11.12.2026.). State is a local wall-clock "H:i"; values
 * outside the list (old data, a calendar click at 06:45) are kept as an option.
 */
final class TimeSelect
{
    /** Usual working day; the list stays short enough to scroll. */
    public const FROM = '06:00';

    public const UNTIL = '22:00';

    public static function make(string $name, int $step = 5): Select
    {
        return Select::make($name)
            ->options(fn (mixed $state) => self::options($step, $state))
            ->formatStateUsing(fn (mixed $state) => self::hourMinute($state))
            ->searchable()
            ->placeholder('--:--')
            ->searchPrompt('Upiši ili odaberi vrijeme, npr. 09:30')
            ->noSearchResultsMessage('Nema takvog vremena u popisu.');
    }

    /**
     * @return array<string, string> "H:i" => "H:i"
     */
    public static function options(int $step = 5, mixed $current = null): array
    {
        [$fromH, $fromM] = array_map('intval', explode(':', self::FROM));
        [$untilH, $untilM] = array_map('intval', explode(':', self::UNTIL));
        $times = [];

        for ($minute = $fromH * 60 + $fromM; $minute <= $untilH * 60 + $untilM; $minute += $step) {
            $time = sprintf('%02d:%02d', intdiv($minute, 60), $minute % 60);
            $times[$time] = $time;
        }

        if ($current = self::hourMinute($current)) {
            $times[$current] = $current;
            ksort($times);
        }

        return $times;
    }

    /** "8:00", "08:00:00" or "2026-12-03 08:00:00" → "08:00"; anything else → null. */
    public static function hourMinute(mixed $state): ?string
    {
        if (! is_string($state) || $state === '') {
            return null;
        }

        try {
            return substr(LocalTime::normalize($state), 0, 5);
        } catch (InvalidArgumentException) {
            return null;
        }
    }
}
