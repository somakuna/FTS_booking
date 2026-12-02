<?php

namespace App\Events;

use App\Models\Appointment;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Dispatched by MoveAppointment; the `moved` mail (Faza 6) listens to it.
 */
class AppointmentMoved
{
    use Dispatchable;

    public function __construct(
        public Appointment $appointment,
        public CarbonImmutable $previousStart,
        public bool $notifyPatient = false,
    ) {}
}
