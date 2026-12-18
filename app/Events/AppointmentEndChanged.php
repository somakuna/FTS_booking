<?php

namespace App\Events;

use App\Models\Appointment;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Dispatched by ChangeAppointmentEnd; the staff bell (RingStaffBell) listens
 * to it. No patient mail.
 */
class AppointmentEndChanged
{
    use Dispatchable;

    public function __construct(
        public Appointment $appointment,
        public CarbonImmutable $previousEnd,
    ) {}
}
