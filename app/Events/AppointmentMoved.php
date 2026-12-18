<?php

namespace App\Events;

use App\Models\Appointment;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Dispatched by MoveAppointment; the `moved` mail (Faza 6) and the staff
 * bell (RingStaffBell) listen to it. `notifyStaff` is off for "Promijeni
 * djelatnika" on many appointments, which rings once per person instead.
 */
class AppointmentMoved
{
    use Dispatchable;

    public function __construct(
        public Appointment $appointment,
        public CarbonImmutable $previousStart,
        public bool $notifyPatient = false,
        public ?int $previousUserId = null,
        public ?int $previousLocationId = null,
        public bool $notifyStaff = true,
    ) {}
}
