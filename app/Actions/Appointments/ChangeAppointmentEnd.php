<?php

namespace App\Actions\Appointments;

use App\Enums\AppointmentStatus;
use App\Events\AppointmentEndChanged;
use App\Exceptions\InvalidStatusTransition;
use App\Exceptions\SlotTakenException;
use App\Models\Appointment;
use App\Models\User;
use App\Services\Availability\AvailabilityService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Staff set the end of an appointment by hand, e.g. a 90-minute first
 * consultation expected to take 40 (user request 17.12.2026.,
 * docs/04-dostupnost.md → Trajanje termina). A shorter appointment frees
 * the rest at once; a longer one is re-checked like a move (transaction,
 * lock, AvailabilityService) and, when not free, needs $force and is
 * marked outside_policy. Start, status and patient mails stay as they are.
 */
final class ChangeAppointmentEnd
{
    /** Still ahead or under way: only these hold time in the schedule. */
    public const CHANGEABLE = [
        AppointmentStatus::PendingVerification,
        AppointmentStatus::Booked,
        AppointmentStatus::PatientConfirmed,
        AppointmentStatus::Arrived,
    ];

    public function __construct(private AvailabilityService $availability) {}

    /**
     * @throws SlotTakenException when a longer appointment is not free and not forced (shortening never needs it)
     * @throws InvalidStatusTransition when the status does not hold time
     * @throws \InvalidArgumentException when the end is not after the start or on another day
     */
    public function __invoke(Appointment $appointment, CarbonImmutable $end, bool $force = false, ?CarbonImmutable $now = null): Appointment
    {
        if (! in_array($appointment->status, self::CHANGEABLE, true)) {
            throw new InvalidStatusTransition("The end of an appointment in status {$appointment->status->value} cannot be changed.");
        }

        if (! self::isValidEnd($appointment->starts_at, $end)) {
            throw new \InvalidArgumentException('The end must be after the start, on the same day.');
        }

        $service = $appointment->service;
        $duration = (int) $appointment->starts_at->diffInMinutes($end);

        $previousEnd = $appointment->ends_at;

        $changed = DB::transaction(function () use ($appointment, $end, $force, $now, $service, $duration) {
            $locked = User::query()->whereKey($appointment->user_id)->lockForUpdate()->firstOrFail();

            $free = $this->availability->isSlotFree(
                $locked,
                $appointment->location,
                $service,
                $appointment->starts_at,
                enforcePolicy: false,
                ignoreAppointmentId: $appointment->id,
                now: $now ?? CarbonImmutable::now(),
                durationMinutes: $duration,
            );

            if (! $free && ! $force && $end->gt($appointment->ends_at)) {
                throw new SlotTakenException;
            }

            $appointment->fill([
                'ends_at' => $end,
                'blocked_until' => $end->addMinutes($service->buffer_after_minutes),
                'outside_policy' => ! $free,
            ])->save();

            return $appointment;
        });

        AppointmentEndChanged::dispatch($changed, $previousEnd);

        return $changed;
    }

    /** At least a minute after the start and still on the same local day (24:00 at most). */
    public static function isValidEnd(CarbonImmutable $start, CarbonImmutable $end): bool
    {
        $tz = config('booking.timezone');

        return $end->getTimestamp() - $start->getTimestamp() >= 60
            && $end->lte($start->setTimezone($tz)->startOfDay()->addDay());
    }
}
