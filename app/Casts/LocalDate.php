<?php

namespace App\Casts;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * A calendar date without time, stored as "Y-m-d".
 *
 * Returned as midnight in the app timezone (UTC) so Filament date pickers and
 * date columns do not shift it by a day. It is a *local calendar date*: to get
 * a moment in time, combine `->format('Y-m-d')` with a time in
 * config('booking.timezone').
 *
 * Laravel's `date` cast stores "Y-m-d H:i:s", which breaks string comparisons
 * against DATE columns on SQLite; this cast always stores "Y-m-d".
 *
 * @implements CastsAttributes<CarbonImmutable, CarbonImmutable|DateTimeInterface|string>
 */
class LocalDate implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?CarbonImmutable
    {
        if ($value === null || $value === '') {
            return null;
        }

        return CarbonImmutable::createFromFormat('!Y-m-d', substr((string) $value, 0, 10), config('app.timezone'));
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if ($value instanceof DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        return CarbonImmutable::parse($value, config('booking.timezone'))->format('Y-m-d');
    }
}
