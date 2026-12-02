<?php

namespace App\Actions\Appointments;

use App\Models\Appointment;
use SensitiveParameter;

/**
 * Result of CreateAppointment. Plain tokens exist only here (for the
 * e-mail links); the database stores their hashes.
 */
final readonly class CreatedAppointment
{
    public function __construct(
        public Appointment $appointment,
        #[SensitiveParameter] public string $manageToken,
        #[SensitiveParameter] public ?string $verificationToken = null,
    ) {}
}
