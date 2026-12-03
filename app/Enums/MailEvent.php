<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * docs/08-emailovi.md → Događaji.
 */
enum MailEvent: string implements HasLabel
{
    case Verification = 'verification';
    case Booked = 'booked';
    case NewBookingStaff = 'new_booking_staff';
    case Reminder = 'reminder';
    case PatientConfirmedStaff = 'patient_confirmed_staff';
    case CancelledByPatient = 'cancelled_by_patient';
    case CancelledByPatientStaff = 'cancelled_by_patient_staff';
    case CancelledByClinic = 'cancelled_by_clinic';
    case Moved = 'moved';
    case FollowupBooked = 'followup_booked';
    case DailyAgenda = 'daily_agenda';
    case Manual = 'manual';

    public function recipient(): MailRecipient
    {
        return match ($this) {
            self::NewBookingStaff, self::PatientConfirmedStaff, self::CancelledByPatientStaff, self::DailyAgenda => MailRecipient::Staff,
            default => MailRecipient::Patient,
        };
    }

    /** Mails with a calendar file (.ics). */
    public function hasCalendarFile(): bool
    {
        return in_array($this, [self::Booked, self::Moved, self::FollowupBooked], true);
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::Verification => 'Potvrda online rezervacije (link)',
            self::Booked => 'Termin rezerviran',
            self::NewBookingStaff => 'Nova online rezervacija (djelatniku)',
            self::Reminder => 'Podsjetnik',
            self::PatientConfirmedStaff => 'Pacijent potvrdio dolazak (djelatniku)',
            self::CancelledByPatient => 'Pacijent otkazao',
            self::CancelledByPatientStaff => 'Pacijent otkazao (djelatniku)',
            self::CancelledByClinic => 'Ustanova otkazala',
            self::Moved => 'Termin premješten',
            self::FollowupBooked => 'Zakazana kontrola',
            self::DailyAgenda => 'Dnevni raspored (djelatniku)',
            self::Manual => 'Ručno slanje iz termina',
        };
    }
}
