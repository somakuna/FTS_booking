<?php

namespace App\Models;

use App\Casts\LocalDate;
use App\Casts\LocalTime;
use App\Enums\Weekday;
use App\Models\Concerns\BumpsAvailabilityVersion;
use App\Models\Concerns\LogsChanges;
use Carbon\CarbonImmutable;
use Database\Factories\WorkScheduleFactory;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Weekly working hours of a user at a location (local time, Europe/Zagreb).
 *
 * @property Weekday $weekday
 * @property string $starts_at "H:i:s"
 * @property string $ends_at "H:i:s"
 * @property ?CarbonImmutable $valid_from
 * @property ?CarbonImmutable $valid_until
 */
#[Fillable(['user_id', 'location_id', 'weekday', 'starts_at', 'ends_at', 'valid_from', 'valid_until'])]
class WorkSchedule extends Model
{
    /** @use HasFactory<WorkScheduleFactory> */
    use BumpsAvailabilityVersion, HasFactory, LogsChanges;

    protected function casts(): array
    {
        return [
            'weekday' => Weekday::class,
            'starts_at' => LocalTime::class,
            'ends_at' => LocalTime::class,
            'valid_from' => LocalDate::class,
            'valid_until' => LocalDate::class,
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Location, $this>
     */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    /**
     * Rows valid on the given local date (null bounds = unlimited).
     *
     * @param  Builder<WorkSchedule>  $query
     */
    public function scopeValidOn(Builder $query, DateTimeInterface|string $date): void
    {
        $day = $date instanceof DateTimeInterface ? $date->format('Y-m-d') : $date;

        $query->where(fn (Builder $q) => $q->whereNull('valid_from')->orWhere('valid_from', '<=', $day))
            ->where(fn (Builder $q) => $q->whereNull('valid_until')->orWhere('valid_until', '>=', $day));
    }

    /**
     * Docs/03: for the same user and weekday, intervals must not overlap —
     * not even across different locations — when the validity periods overlap.
     */
    public static function findOverlap(
        int $userId,
        Weekday|int $weekday,
        string $startsAt,
        string $endsAt,
        DateTimeInterface|string|null $validFrom = null,
        DateTimeInterface|string|null $validUntil = null,
        ?int $ignoreId = null,
    ): ?self {
        $start = LocalTime::normalize($startsAt);
        $end = LocalTime::normalize($endsAt);
        $from = self::dateString($validFrom);
        $until = self::dateString($validUntil);

        return self::query()
            ->with('location')
            ->where('user_id', $userId)
            ->where('weekday', $weekday instanceof Weekday ? $weekday->value : $weekday)
            ->where('starts_at', '<', $end)
            ->where('ends_at', '>', $start)
            ->when($until, fn (Builder $q) => $q->where(
                fn (Builder $q) => $q->whereNull('valid_from')->orWhere('valid_from', '<=', $until)
            ))
            ->when($from, fn (Builder $q) => $q->where(
                fn (Builder $q) => $q->whereNull('valid_until')->orWhere('valid_until', '>=', $from)
            ))
            ->when($ignoreId, fn (Builder $q) => $q->whereKeyNot($ignoreId))
            ->orderBy('starts_at')
            ->first();
    }

    private static function dateString(DateTimeInterface|string|null $date): ?string
    {
        if ($date === null || $date === '') {
            return null;
        }

        return $date instanceof DateTimeInterface
            ? $date->format('Y-m-d')
            : CarbonImmutable::parse($date)->format('Y-m-d');
    }
}
