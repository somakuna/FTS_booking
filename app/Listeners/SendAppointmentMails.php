<?php

namespace App\Listeners;

use App\Actions\Appointments\NotifyStaffOfOnlineBooking;
use App\Actions\Appointments\NotifyStaffOfStatusChange;
use App\Enums\Actor;
use App\Enums\AppointmentStatus;
use App\Enums\MailEvent;
use App\Events\AppointmentCreated;
use App\Events\AppointmentMoved;
use App\Events\AppointmentStatusChanged;
use App\Services\Mail\AppointmentMailer;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;

/**
 * Appointment events → mails (docs/08-emailovi.md → Događaji) and the staff
 * bell for a verified online booking. Runs after
 * the transaction commits, so no mail goes out for a rolled-back booking.
 */
class SendAppointmentMails implements ShouldHandleEventsAfterCommit
{
    public function __construct(
        private AppointmentMailer $mailer,
        private NotifyStaffOfOnlineBooking $notifyStaff,
        private NotifyStaffOfStatusChange $notifyStatusChange,
    ) {}

    public function handleCreated(AppointmentCreated $event): void
    {
        $appointment = $event->appointment;

        if ($event->verificationToken !== null) {
            $this->mailer->toPatient(MailEvent::Verification, $appointment, [
                'link_potvrda_rezervacije' => route('appointment.verification', $event->verificationToken),
            ]);

            return;
        }

        if ($event->notifyPatient) {
            $this->mailer->toPatient(
                $appointment->followup_of_id ? MailEvent::FollowupBooked : MailEvent::Booked,
                $appointment,
            );
        }
    }

    public function handleStatusChanged(AppointmentStatusChanged $event): void
    {
        $appointment = $event->appointment;
        $staff = $appointment->user;

        // Confirmed or cancelled in the admin by someone else: bell for the
        // assigned staff member ("Vrati na …" is an undo, not news).
        if ($event->actor === Actor::Clinic && ! ($event->context['undo'] ?? false)) {
            ($this->notifyStatusChange)($appointment, $event->to, auth()->user());
        }

        match (true) {
            // Verified online booking: by the patient's link, or confirmed by
            // staff in the admin (patient mail only when asked for; no bell
            // or mail to the staff member who confirmed it themselves).
            $event->to === AppointmentStatus::Booked && in_array($event->from, [AppointmentStatus::PendingVerification, AppointmentStatus::Expired], true) => (function () use ($event, $appointment, $staff) {
                $byPatient = $event->actor === Actor::Patient;

                if ($byPatient || ($event->context['notify_patient'] ?? false)) {
                    $this->mailer->toPatient(MailEvent::Booked, $appointment);
                }

                if (! $byPatient && $staff && ($event->context['confirmed_by'] ?? null) === $staff->id) {
                    return;
                }

                ($this->notifyStaff)($appointment);

                if ($staff?->notify_new_booking) {
                    $this->mailer->toStaff(MailEvent::NewBookingStaff, $appointment, $staff);
                }
            })(),

            $event->to === AppointmentStatus::PatientConfirmed && $event->actor === Actor::Patient => $staff
                ? $this->mailer->toStaff(MailEvent::PatientConfirmedStaff, $appointment, $staff)
                : null,

            $event->to === AppointmentStatus::Cancelled && $event->actor === Actor::Patient => (function () use ($appointment, $staff) {
                $this->mailer->toPatient(MailEvent::CancelledByPatient, $appointment);

                if ($staff?->notify_cancellation) {
                    $this->mailer->toStaff(MailEvent::CancelledByPatientStaff, $appointment, $staff);
                }
            })(),

            $event->to === AppointmentStatus::Cancelled && $event->actor === Actor::Clinic && ($event->context['notify_patient'] ?? false) => $this->mailer->toPatient(MailEvent::CancelledByClinic, $appointment),

            default => null,
        };
    }

    public function handleMoved(AppointmentMoved $event): void
    {
        if ($event->notifyPatient) {
            $this->mailer->toPatient(MailEvent::Moved, $event->appointment);
        }
    }
}
