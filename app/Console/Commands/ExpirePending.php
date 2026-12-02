<?php

namespace App\Console\Commands;

use App\Enums\Actor;
use App\Enums\AppointmentStatus;
use App\Exceptions\InvalidStatusTransition;
use App\Models\Appointment;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Online bookings whose verification link was not clicked in time become
 * `expired` (docs/05-javni-booking.md). They stop occupying the slot as soon
 * as the link expires anyway (AvailabilityService); this only cleans up the
 * status. Runs every 5 minutes.
 */
#[Signature('booking:expire-pending')]
#[Description('Označava istekle nepotvrđene online rezervacije')]
class ExpirePending extends Command
{
    public function handle(): int
    {
        $now = CarbonImmutable::now();
        $count = 0;

        Appointment::query()
            ->where('status', AppointmentStatus::PendingVerification->value)
            ->where('verification_expires_at', '<=', $now->utc()->format('Y-m-d H:i:s'))
            ->orderBy('id')
            ->lazyById(100)
            ->each(function (Appointment $appointment) use ($now, &$count) {
                try {
                    $appointment->transitionTo(AppointmentStatus::Expired, Actor::System, ['now' => $now]);
                    $count++;
                } catch (InvalidStatusTransition) {
                    // verified in the meantime
                }
            });

        $this->info("Isteklo: {$count}");

        return self::SUCCESS;
    }
}
