<?php

namespace App\Casts;

use DateTimeInterface;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * A wall-clock time in the booking timezone, stored as "H:i:s".
 * Accepts "8:00", "08:00", "08:00:00" or a DateTimeInterface.
 *
 * @implements CastsAttributes<string, DateTimeInterface|string>
 */
class LocalTime implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return $value === null || $value === '' ? null : self::normalize((string) $value);
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return $value instanceof DateTimeInterface ? $value->format('H:i:s') : self::normalize((string) $value);
    }

    /**
     * "8:00", "08:00:00" or a Filament TimePicker state "2026-12-03 08:00:00"
     * (the non-native picker keeps a date in its raw state) → "08:00:00".
     */
    public static function normalize(string $time): string
    {
        if (! preg_match('/^(?:\d{4}-\d{2}-\d{2}[ T])?(\d{1,2}):(\d{2})(?::(\d{2}))?$/', trim($time), $m) || (int) $m[1] > 24 || (int) $m[2] > 59) {
            throw new InvalidArgumentException('Invalid time.');
        }

        return sprintf('%02d:%02d:%02d', $m[1], $m[2], $m[3] ?? 0);
    }
}
