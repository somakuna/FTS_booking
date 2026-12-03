<?php

namespace App\Models;

use App\Casts\LocalDate;
use App\Casts\LocalTime;
use App\Enums\ExceptionSource;
use App\Enums\ExceptionType;
use App\Models\Concerns\BumpsAvailabilityVersion;
use App\Models\Concerns\LogsChanges;
use Carbon\CarbonImmutable;
use Database\Factories\ScheduleExceptionFactory;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use InvalidArgumentException;

/**
 * Closed days/hours (holidays, leave) or extra opening hours.
 * user_id / location_id null = applies to all users / locations.
 *
 * @property ExceptionType $type
 * @property ExceptionSource $source
 * @property CarbonImmutable $date_from
 * @property CarbonImmutable $date_until
 * @property ?string $time_from
 * @property ?string $time_until
 */
#[Fillable([
    'user_id',
    'location_id',
    'type',
    'date_from',
    'date_until',
    'time_from',
    'time_until',
    'reason',
    'source',
    'created_by',
])]
class ScheduleException extends Model
{
    /** @use HasFactory<ScheduleExceptionFactory> */
    use BumpsAvailabilityVersion, HasFactory, LogsChanges, MassPrunable, SoftDeletes;

    protected $attributes = [
        'source' => 'manual',
    ];

    /**
     * Long-past exceptions (also soft-deleted ones) go away for good, monthly
     * via `model:prune` (config booking.schedule_exceptions_keep_years).
     *
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        $cutoff = CarbonImmutable::now(config('booking.timezone'))
            ->subYears((int) config('booking.schedule_exceptions_keep_years'))
            ->toDateString();

        return static::withTrashed()->where('date_until', '<', $cutoff);
    }

    protected static function booted(): void
    {
        static::creating(function (ScheduleException $exception) {
            $exception->created_by ??= auth()->id();
        });

        static::saving(function (ScheduleException $exception) {
            $exception->date_until ??= $exception->date_from;
            $exception->assertValid();
        });
    }

    protected function casts(): array
    {
        return [
            'type' => ExceptionType::class,
            'source' => ExceptionSource::class,
            'date_from' => LocalDate::class,
            'date_until' => LocalDate::class,
            'time_from' => LocalTime::class,
            'time_until' => LocalTime::class,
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
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isWholeDay(): bool
    {
        return $this->time_from === null && $this->time_until === null;
    }

    /**
     * Exceptions whose date range contains the given local date.
     *
     * @param  Builder<ScheduleException>  $query
     */
    public function scopeCovering(Builder $query, DateTimeInterface|string $date): void
    {
        $day = $date instanceof DateTimeInterface ? $date->format('Y-m-d') : $date;

        $query->where('date_from', '<=', $day)->where('date_until', '>=', $day);
    }

    /**
     * Exceptions that concern the given user at the given location
     * (null columns mean "everyone" / "everywhere").
     *
     * @param  Builder<ScheduleException>  $query
     */
    public function scopeAppliesTo(Builder $query, int $userId, int $locationId): void
    {
        $query->where(fn (Builder $q) => $q->whereNull('user_id')->orWhere('user_id', $userId))
            ->where(fn (Builder $q) => $q->whereNull('location_id')->orWhere('location_id', $locationId));
    }

    /**
     * Domain invariants; the Filament form shows the same rules as messages.
     */
    public function assertValid(): void
    {
        if ($this->date_until->lt($this->date_from)) {
            throw new InvalidArgumentException('date_until must not be before date_from.');
        }

        if (($this->time_from === null) !== ($this->time_until === null)) {
            throw new InvalidArgumentException('Both times or none must be set.');
        }

        if ($this->time_from !== null && $this->time_from >= $this->time_until) {
            throw new InvalidArgumentException('time_until must be after time_from.');
        }

        if ($this->type === ExceptionType::ExtraOpen
            && ($this->user_id === null || $this->location_id === null || $this->time_from === null)) {
            throw new InvalidArgumentException('extra_open requires user, location and times.');
        }
    }
}
