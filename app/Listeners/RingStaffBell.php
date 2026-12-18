<?php

namespace App\Listeners;

use App\Actions\Appointments\NotifyStaffOfAppointmentChange;
use App\Enums\Actor;
use App\Enums\AppointmentSource;
use App\Events\AppointmentCreated;
use App\Events\AppointmentEndChanged;
use App\Events\AppointmentMoved;
use App\Events\AppointmentStatusChanged;
use App\Models\User;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;

/**
 * Appointment changed in the admin by someone else → bell for the staff
 * member it concerns (docs/06-admin.md → Obavijesti). The one who clicked is
 * the logged-in user; without one (patient link, console, scheduler) nothing
 * rings. The online-booking bell stays with SendAppointmentMails, as it goes
 * with the "Nova rezervacija" mail.
 */
class RingStaffBell implements ShouldHandleEventsAfterCommit
{
    public function __construct(private NotifyStaffOfAppointmentChange $notify) {}

    public function handleCreated(AppointmentCreated $event): void
    {
        if ($event->appointment->source !== AppointmentSource::Online) {
            $this->notify->assigned($event->appointment, $this->by());
        }
    }

    public function handleMoved(AppointmentMoved $event): void
    {
        $appointment = $event->appointment;

        if (! $event->notifyStaff) {
            return;
        }

        $previous = $event->previousUserId !== null && $event->previousUserId !== $appointment->user_id
            ? User::query()->find($event->previousUserId)
            : null;

        if ($previous) {
            $this->notify->assigned($appointment, $this->by(), $previous);
            $this->notify->reassignedAway($appointment, $previous, $event->previousStart, $this->by());

            return;
        }

        $sameLocation = $event->previousLocationId === null || $event->previousLocationId === $appointment->location_id;

        if (! $sameLocation || ! $event->previousStart->equalTo($appointment->starts_at)) {
            $this->notify->moved($appointment, $event->previousStart, $this->by());
        }
    }

    public function handleEndChanged(AppointmentEndChanged $event): void
    {
        if (! $event->previousEnd->equalTo($event->appointment->ends_at)) {
            $this->notify->endChanged($event->appointment, $event->previousEnd, $this->by());
        }
    }

    public function handleStatusChanged(AppointmentStatusChanged $event): void
    {
        if ($event->actor === Actor::Clinic && ! ($event->context['undo'] ?? false)) {
            $this->notify->statusChanged($event->appointment, $event->from, $event->to, $this->by());
        }
    }

    private function by(): ?User
    {
        $user = auth()->user();

        return $user instanceof User ? $user : null;
    }
}
