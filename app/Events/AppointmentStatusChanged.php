<?php

namespace App\Events;

use App\Enums\Actor;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Mails (Faza 6) listen to this event.
 */
class AppointmentStatusChanged
{
    use Dispatchable;

    /**
     * @param  array<string, mixed>  $context  e.g. ['notify_patient' => true]
     */
    public function __construct(
        public Appointment $appointment,
        public AppointmentStatus $from,
        public AppointmentStatus $to,
        public Actor $actor,
        public array $context = [],
    ) {}
}
