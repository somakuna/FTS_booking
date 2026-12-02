<?php

namespace App\Actions\Appointments;

use App\Enums\Actor;
use App\Enums\AppointmentStatus;
use App\Exceptions\InvalidStatusTransition;
use App\Models\Appointment;
use Carbon\CarbonImmutable;

/**
 * Cancel by the patient (link, within the cancel notice) or by the clinic
 * (with a reason, optionally notifying the patient).
 */
final class CancelAppointment
{
    /**
     * @throws InvalidStatusTransition (e.g. patient after the deadline)
     */
    public function __invoke(
        Appointment $appointment,
        Actor $by,
        ?string $reason = null,
        bool $notifyPatient = true,
        ?CarbonImmutable $now = null,
    ): Appointment {
        return $appointment->transitionTo(AppointmentStatus::Cancelled, $by, [
            'reason' => $by === Actor::Clinic ? $reason : null,
            'notify_patient' => $by === Actor::Clinic && $notifyPatient,
            'now' => $now ?? CarbonImmutable::now(),
        ]);
    }
}
