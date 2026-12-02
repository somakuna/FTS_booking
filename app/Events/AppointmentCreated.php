<?php

namespace App\Events;

use App\Models\Appointment;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Dispatched by CreateAppointment. The plain manage token exists only here
 * (the database has its hash), so the confirmation mail (Faza 6) is built
 * from this event.
 */
class AppointmentCreated
{
    use Dispatchable;

    public function __construct(
        public Appointment $appointment,
        public string $manageToken,
        public ?string $verificationToken = null,
        public bool $notifyPatient = false,
    ) {}
}
