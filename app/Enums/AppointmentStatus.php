<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * docs/09-statusi.md. Transitions are implemented in Faza 3 (transitionTo).
 */
enum AppointmentStatus: string implements HasColor, HasLabel
{
    case PendingVerification = 'pending_verification';
    case Expired = 'expired';
    case Booked = 'booked';
    case PatientConfirmed = 'patient_confirmed';
    case Arrived = 'arrived';
    case Completed = 'completed';
    case NoShow = 'no_show';
    case Cancelled = 'cancelled';

    /**
     * Statuses that always occupy time. `pending_verification` occupies time
     * only while verification_expires_at > now (handled by the query scope).
     *
     * @return list<self>
     */
    public static function alwaysOccupying(): array
    {
        return [self::Booked, self::PatientConfirmed, self::Arrived, self::Completed, self::NoShow];
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::PendingVerification => 'Čeka potvrdu emaila',
            self::Expired => 'Istekao',
            self::Booked => 'Rezerviran',
            self::PatientConfirmed => 'Potvrdio dolazak',
            self::Arrived => 'Došao',
            self::Completed => 'Završen',
            self::NoShow => 'Nije došao',
            self::Cancelled => 'Otkazan',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::PendingVerification => 'warning',
            self::Expired, self::Cancelled => 'gray',
            self::Booked => 'info',
            self::PatientConfirmed => 'primary',
            self::Arrived, self::Completed => 'success',
            self::NoShow => 'danger',
        };
    }
}
