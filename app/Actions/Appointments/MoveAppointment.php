<?php

namespace App\Actions\Appointments;

use App\Enums\AppointmentStatus;
use App\Events\AppointmentMoved;
use App\Exceptions\InvalidStatusTransition;
use App\Exceptions\SlotTakenException;
use App\Models\Appointment;
use App\Models\Location;
use App\Models\User;
use App\Services\Availability\AvailabilityService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The only way to move an appointment (CLAUDE.md rule 4). Same as
 * CreateAppointment, but the appointment itself does not count as occupied.
 * Moving is not a status change, but a confirmed appointment goes back to
 * `booked` (docs/09-statusi.md → Premještanje). Staff only. The
 * appointment keeps its own length, also one set by hand.
 */
final class MoveAppointment
{
    private const MOVABLE = [AppointmentStatus::Booked, AppointmentStatus::PatientConfirmed];

    public function __construct(private AvailabilityService $availability) {}

    /**
     * @throws SlotTakenException when not free and not forced
     */
    public function __invoke(
        Appointment $appointment,
        CarbonImmutable $start,
        ?User $user = null,
        ?Location $location = null,
        bool $force = false,
        ?CarbonImmutable $now = null,
        bool $notifyPatient = false,
        bool $notifyStaff = true,
    ): Appointment {
        if (! in_array($appointment->status, self::MOVABLE, true)) {
            throw new InvalidStatusTransition("Appointment in status {$appointment->status->value} cannot be moved.");
        }

        $now ??= CarbonImmutable::now();
        $userId = $user?->id ?? $appointment->user_id;
        $location ??= $appointment->location;
        $service = $appointment->service;
        $previousStart = $appointment->starts_at;
        [$previousUserId, $previousLocationId] = [$appointment->user_id, $appointment->location_id];
        $duration = $appointment->durationMinutes();

        $moved = DB::transaction(function () use ($appointment, $start, $userId, $location, $service, $force, $now, $duration) {
            $locked = User::query()->whereKey($userId)->lockForUpdate()->firstOrFail();

            $free = $this->availability->isSlotFree(
                $locked,
                $location,
                $service,
                $start,
                enforcePolicy: false,
                ignoreAppointmentId: $appointment->id,
                now: $now,
                durationMinutes: $duration,
            );

            if (! $free && ! $force) {
                throw new SlotTakenException;
            }

            $appointment->fill([
                'user_id' => $locked->id,
                'location_id' => $location->id,
                'starts_at' => $start,
                'ends_at' => $start->addMinutes($duration),
                'blocked_from' => $start->subMinutes($service->buffer_before_minutes),
                'blocked_until' => $start->addMinutes($duration + $service->buffer_after_minutes),
                'outside_policy' => ! $free,
            ]);

            // Relations loaded before the move would still name the old ones (bell, mail).
            $appointment->setRelation('user', $locked)->setRelation('location', $location);
            $appointment->resetStatusAfterMove();

            try {
                $appointment->save();
            } finally {
                $appointment->forgetStatusChangePermission();
            }

            return $appointment;
        });

        AppointmentMoved::dispatch($moved, $previousStart, $notifyPatient, $previousUserId, $previousLocationId, $notifyStaff);

        return $moved;
    }
}
