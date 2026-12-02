<?php

namespace App\Models;

use App\Casts\UtcDateTime;
use App\Enums\AppointmentSource;
use App\Enums\AppointmentStatus;
use App\Models\Concerns\BumpsAvailabilityVersion;
use App\Models\Concerns\LogsChanges;
use Carbon\CarbonImmutable;
use Database\Factories\AppointmentFactory;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Faza 2: schema, casts and the "occupies time" scope used by
 * AvailabilityService. Creating/moving (CreateAppointment, MoveAppointment)
 * and transitionTo() come in Faza 3 — do not write status directly.
 *
 * @property CarbonImmutable $starts_at
 * @property CarbonImmutable $ends_at
 * @property CarbonImmutable $blocked_from
 * @property CarbonImmutable $blocked_until
 * @property AppointmentStatus $status
 */
class Appointment extends Model
{
    /** @use HasFactory<AppointmentFactory> */
    use BumpsAvailabilityVersion, HasFactory, LogsChanges, SoftDeletes;

    protected $guarded = ['id'];

    /** @var array<int, string> */
    protected array $activityRedacted = ['custom_fields', 'cancellation_reason'];

    /** @var array<int, string> */
    protected array $activityIgnored = ['verification_token_hash', 'manage_token_hash'];

    protected function casts(): array
    {
        return [
            'starts_at' => UtcDateTime::class,
            'ends_at' => UtcDateTime::class,
            'blocked_from' => UtcDateTime::class,
            'blocked_until' => UtcDateTime::class,
            'verification_expires_at' => UtcDateTime::class,
            'verified_at' => UtcDateTime::class,
            'patient_confirmed_at' => UtcDateTime::class,
            'arrived_at' => UtcDateTime::class,
            'completed_at' => UtcDateTime::class,
            'cancelled_at' => UtcDateTime::class,
            'status' => AppointmentStatus::class,
            'source' => AppointmentSource::class,
            'custom_fields' => 'encrypted:array',
            'outside_policy' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Patient, $this>
     */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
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
     * @return BelongsTo<Service, $this>
     */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    /**
     * Appointments that occupy the user's time (docs/09-statusi.md):
     * pending_verification only until its link expires.
     *
     * @param  Builder<Appointment>  $query
     */
    public function scopeOccupying(Builder $query, ?DateTimeInterface $now = null): void
    {
        $now = CarbonImmutable::instance($now ?? now())->utc()->format('Y-m-d H:i:s');

        $query->where(fn (Builder $q) => $q
            ->whereIn('status', array_map(fn (AppointmentStatus $s) => $s->value, AppointmentStatus::alwaysOccupying()))
            ->orWhere(fn (Builder $q) => $q
                ->where('status', AppointmentStatus::PendingVerification->value)
                ->where('verification_expires_at', '>', $now)));
    }

    /**
     * Blocked interval [blocked_from, blocked_until) overlaps [from, until).
     *
     * @param  Builder<Appointment>  $query
     */
    public function scopeBlockingBetween(Builder $query, DateTimeInterface $from, DateTimeInterface $until): void
    {
        $query->where('blocked_from', '<', CarbonImmutable::instance($until)->utc()->format('Y-m-d H:i:s'))
            ->where('blocked_until', '>', CarbonImmutable::instance($from)->utc()->format('Y-m-d H:i:s'));
    }
}
