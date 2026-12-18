<?php

namespace App\Models;

use App\Casts\UtcDateTime;
use App\Enums\Actor;
use App\Enums\AppointmentSource;
use App\Enums\AppointmentStatus;
use App\Enums\CancelledBy;
use App\Events\AppointmentStatusChanged;
use App\Exceptions\InvalidStatusTransition;
use App\Exceptions\SlotTakenException;
use App\Models\Concerns\BumpsAvailabilityVersion;
use App\Models\Concerns\LogsChanges;
use App\Services\Availability\AvailabilityService;
use App\Services\Availability\BookingPolicy;
use App\Support\Token;
use Carbon\CarbonImmutable;
use Database\Factories\AppointmentFactory;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use LogicException;
use Spatie\Tags\HasTags;

/**
 * Created/moved only via CreateAppointment / MoveAppointment (CLAUDE.md
 * rule 4); status changes only via transitionTo() (rule 5) — a direct
 * status update throws.
 *
 * @property CarbonImmutable $starts_at
 * @property CarbonImmutable $ends_at
 * @property CarbonImmutable $blocked_from
 * @property CarbonImmutable $blocked_until
 * @property AppointmentStatus $status
 * @property ?CancelledBy $cancelled_by
 */
class Appointment extends Model
{
    /** @use HasFactory<AppointmentFactory> */
    use BumpsAvailabilityVersion, HasFactory, HasTags, LogsChanges, SoftDeletes;

    /**
     * Explicit list instead of $guarded: with $guarded Laravel reads the
     * table's columns from the database on the first fill() of a request.
     *
     * @var list<string>
     */
    protected $fillable = [
        'patient_id', 'user_id', 'location_id', 'service_id',
        'starts_at', 'ends_at', 'blocked_from', 'blocked_until',
        'status', 'source', 'created_by', 'custom_fields', 'outside_policy',
        'verification_token_hash', 'verification_expires_at',
        'manage_token_hash', 'manage_token_encrypted',
        'verified_at', 'patient_confirmed_at', 'arrived_at', 'completed_at',
        'cancelled_at', 'cancelled_by', 'cancellation_reason', 'followup_of_id',
        'created_at', 'updated_at', 'deleted_at',
    ];

    /** Set only inside transitionTo() / resetStatusAfterMove(). */
    private bool $statusChangeAllowed = false;

    protected static function booted(): void
    {
        static::updating(function (Appointment $appointment) {
            if ($appointment->isDirty('status') && ! $appointment->statusChangeAllowed) {
                throw new LogicException('Change the appointment status only via transitionTo().');
            }
        });
    }

    /**
     * The only way to change the status (docs/09-statusi.md).
     *
     * Context: `now` (CarbonImmutable), `reason` (cancel by clinic),
     * `force` (restore a cancelled appointment into a taken slot),
     * anything else is passed to the AppointmentStatusChanged event.
     *
     * @param  array<string, mixed>  $context
     *
     * @throws InvalidStatusTransition
     * @throws SlotTakenException
     */
    public function transitionTo(AppointmentStatus $to, Actor $actor = Actor::Clinic, array $context = []): static
    {
        $from = $this->status;
        $now = $context['now'] ?? CarbonImmutable::now();

        if (! $from->canTransitionTo($to, $actor)) {
            throw InvalidStatusTransition::make($from, $to, $actor);
        }

        DB::transaction(function () use ($from, $to, $actor, $context, $now) {
            match ($to) {
                AppointmentStatus::Booked => match ($from) {
                    AppointmentStatus::Cancelled => $this->restoreFromCancelled((bool) ($context['force'] ?? false), $now),
                    // Undo: the appointment kept its time all along, no slot check.
                    AppointmentStatus::Arrived, AppointmentStatus::Completed, AppointmentStatus::NoShow => $this->clearVisit(),
                    default => $this->markVerified($actor, (bool) ($context['force'] ?? false), $now),
                },
                AppointmentStatus::PatientConfirmed => $this->patient_confirmed_at = $now,
                AppointmentStatus::Arrived => $this->arrived_at ??= $now,
                AppointmentStatus::Completed => $this->markCompleted($now),
                AppointmentStatus::NoShow => $this->assertStarted($from, $actor, $now),
                AppointmentStatus::Cancelled => $this->markCancelled($from, $actor, $context['reason'] ?? null, $now),
                AppointmentStatus::Expired, AppointmentStatus::PendingVerification => null,
            };

            $this->status = $to;
            $this->statusChangeAllowed = true;

            try {
                $this->save();
            } finally {
                $this->statusChangeAllowed = false;
            }
        });

        AppointmentStatusChanged::dispatch($this, $from, $to, $actor, $context);

        return $this;
    }

    /**
     * MoveAppointment: a moved appointment needs a new confirmation
     * (docs/09-statusi.md → Premještanje).
     */
    public function resetStatusAfterMove(): void
    {
        if ($this->status === AppointmentStatus::PatientConfirmed) {
            $this->status = AppointmentStatus::Booked;
            $this->patient_confirmed_at = null;
            $this->statusChangeAllowed = true;
        }
    }

    /** Called by MoveAppointment after saving. */
    public function forgetStatusChangePermission(): void
    {
        $this->statusChangeAllowed = false;
    }

    /**
     * "Vrati na …": Došao / Završen / Nije došao pressed by mistake. Back to
     * the state before the visit — "Potvrdio dolazak" when the patient had
     * confirmed (its time kept), otherwise "Rezerviran". Both steps go
     * through transitionTo(); no mails (docs/09-statusi.md).
     */
    public function undoVisitStatus(): static
    {
        return DB::transaction(function () {
            $confirmedAt = $this->patient_confirmed_at;

            $this->transitionTo(AppointmentStatus::Booked, Actor::Clinic, ['undo' => true]);

            if ($confirmedAt !== null) {
                $this->transitionTo(AppointmentStatus::PatientConfirmed, Actor::Clinic, ['undo' => true, 'now' => CarbonImmutable::instance($confirmedAt)]);
            }

            return $this;
        });
    }

    /**
     * Own length in minutes: the service's, or set by hand (ChangeAppointmentEnd,
     * manual booking). Kept when moved (docs/04-dostupnost.md → Trajanje termina).
     */
    public function durationMinutes(): int
    {
        return (int) $this->starts_at->diffInMinutes($this->ends_at);
    }

    /** The status the undo leads back to. */
    public function statusBeforeVisit(): AppointmentStatus
    {
        return $this->patient_confirmed_at !== null ? AppointmentStatus::PatientConfirmed : AppointmentStatus::Booked;
    }

    private function clearVisit(): void
    {
        $this->arrived_at = null;
        $this->completed_at = null;
    }

    private function markCompleted(CarbonImmutable $now): void
    {
        $this->arrived_at ??= $now;
        $this->completed_at = $now;
    }

    private function assertStarted(AppointmentStatus $from, Actor $actor, CarbonImmutable $now): void
    {
        if ($now->lt($this->starts_at)) {
            throw InvalidStatusTransition::make($from, AppointmentStatus::NoShow, $actor, 'The appointment has not started yet.');
        }
    }

    private function markCancelled(AppointmentStatus $from, Actor $actor, ?string $reason, CarbonImmutable $now): void
    {
        if ($actor === Actor::Patient && ! BookingPolicy::for($this->service)->canCancel($this->starts_at, $now)) {
            throw InvalidStatusTransition::make($from, AppointmentStatus::Cancelled, $actor, 'Cancellation deadline has passed.');
        }

        $this->cancelled_at = $now;
        $this->cancelled_by = $actor === Actor::Patient ? CancelledBy::Patient : CancelledBy::Clinic;
        $this->cancellation_reason = $reason;
    }

    /**
     * pending_verification / expired → booked. The patient's link keeps the
     * held slot; staff confirming by hand (also after expiry, when the slot
     * was released) re-check it like a restore.
     */
    private function markVerified(Actor $actor, bool $force, CarbonImmutable $now): void
    {
        if ($actor === Actor::Clinic) {
            $this->claimSlot($force, $now);
        }

        $this->verified_at = $now;
    }

    private function restoreFromCancelled(bool $force, CarbonImmutable $now): void
    {
        $this->claimSlot($force, $now);

        $this->cancelled_at = null;
        $this->cancelled_by = null;
        $this->cancellation_reason = null;
    }

    /**
     * The appointment's own time must still be free (other appointments,
     * schedule); otherwise only with $force, marked outside_policy.
     *
     * Runs inside transitionTo()'s transaction. The staff row is locked like
     * in CreateAppointment / MoveAppointment, so a concurrent online booking
     * of the same released slot waits and then sees it taken.
     */
    private function claimSlot(bool $force, CarbonImmutable $now): void
    {
        User::query()->whereKey($this->user_id)->lockForUpdate()->first();

        $free = app(AvailabilityService::class)->isSlotFree(
            $this->user,
            $this->location,
            $this->service,
            $this->starts_at,
            enforcePolicy: false,
            ignoreAppointmentId: $this->id,
            now: $now,
            durationMinutes: $this->durationMinutes(),
        );

        if (! $free && ! $force) {
            throw new SlotTakenException;
        }

        if (! $free) {
            $this->outside_policy = true;
        }
    }

    /** @var array<int, string> */
    protected array $activityRedacted = ['custom_fields', 'cancellation_reason'];

    /** @var array<int, string> */
    protected array $activityIgnored = ['verification_token_hash', 'manage_token_hash', 'manage_token_encrypted'];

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
            'manage_token_encrypted' => 'encrypted',
            'outside_policy' => 'boolean',
            'cancelled_by' => CancelledBy::class,
        ];
    }

    /**
     * Sets the manage link token: hash for lookups, encrypted copy for mails
     * (docs/13-odluke.md #18).
     */
    public function setManageToken(string $plain): void
    {
        $this->manage_token_hash = Token::hash($plain);
        $this->manage_token_encrypted = $plain;
    }

    public function manageUrl(): ?string
    {
        return $this->manage_token_encrypted ? route('appointment.manage', $this->manage_token_encrypted) : null;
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
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * The appointment this one is a follow-up of.
     *
     * @return BelongsTo<Appointment, $this>
     */
    public function followupOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'followup_of_id');
    }

    /**
     * @return HasMany<Appointment, $this>
     */
    public function followups(): HasMany
    {
        return $this->hasMany(self::class, 'followup_of_id');
    }

    /**
     * @return MorphMany<Comment, $this>
     */
    public function comments(): MorphMany
    {
        return $this->morphMany(Comment::class, 'commentable');
    }

    /**
     * @return HasMany<MailLog, $this>
     */
    public function mailLogs(): HasMany
    {
        return $this->hasMany(MailLog::class);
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
