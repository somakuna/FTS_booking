<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * docs/09-statusi.md. Change status only via Appointment::transitionTo().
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

    /**
     * Shown in calendars and the agenda unless the status filter says otherwise.
     *
     * @return list<self>
     */
    public static function shownByDefault(): array
    {
        return array_values(array_filter(self::cases(), fn (self $s) => ! in_array($s, [self::Cancelled, self::Expired], true)));
    }

    /**
     * Allowed transitions and who may trigger them (docs/09-statusi.md).
     *
     * @return array<string, list<Actor>> target status value => actors
     */
    public function transitions(): array
    {
        $clinic = [Actor::Clinic];

        return match ($this) {
            self::PendingVerification => [
                // Clinic: confirmed by phone, for people who don't manage the mail.
                self::Booked->value => [Actor::Patient, Actor::Clinic],
                self::Expired->value => [Actor::System],
                self::Cancelled->value => $clinic,
            ],
            self::Booked => [
                self::PatientConfirmed->value => [Actor::Patient, Actor::Clinic],
                self::Arrived->value => $clinic,
                self::Completed->value => $clinic,
                self::NoShow->value => $clinic,
                self::Cancelled->value => [Actor::Patient, Actor::Clinic],
            ],
            self::PatientConfirmed => [
                self::Arrived->value => $clinic,
                self::Completed->value => $clinic,
                self::NoShow->value => $clinic,
                self::Cancelled->value => [Actor::Patient, Actor::Clinic],
            ],
            // Back to booked: "Vrati na …" when a button was pressed by mistake
            // (Appointment::undoVisitStatus(); user request 06.12.2026.).
            self::Arrived => [
                self::Completed->value => $clinic,
                self::Booked->value => $clinic,
            ],
            // Corrections by staff (came late after all).
            self::NoShow => [
                self::Arrived->value => $clinic,
                self::Completed->value => $clinic,
                self::Booked->value => $clinic,
            ],
            // Completed means arrived too: only the undo, no "Došao".
            self::Completed => [
                self::Booked->value => $clinic,
            ],
            self::Cancelled => [
                self::Booked->value => $clinic,
            ],
            // The link was not clicked in time: staff may still confirm it.
            self::Expired => [
                self::Booked->value => $clinic,
            ],
        };
    }

    public function canTransitionTo(self $to, Actor $actor = Actor::Clinic): bool
    {
        return in_array($actor, $this->transitions()[$to->value] ?? [], true);
    }

    /**
     * Statuses staff can move to from here (for showing only allowed actions).
     *
     * @return list<self>
     */
    public function nextFor(Actor $actor = Actor::Clinic): array
    {
        return array_values(array_filter(self::cases(), fn (self $to) => $this->canTransitionTo($to, $actor)));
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

    /**
     * Small status mark in the corner of calendar events: heroicon + hex colour.
     *
     * @return array{icon: string, color: string}
     */
    public function calendarMark(): array
    {
        return match ($this) {
            self::PendingVerification => ['icon' => 'heroicon-m-clock', 'color' => '#d97706'],
            self::Expired => ['icon' => 'heroicon-m-x-mark', 'color' => '#6b7280'],
            self::Booked => ['icon' => 'heroicon-m-calendar', 'color' => '#0284c7'],
            self::PatientConfirmed => ['icon' => 'heroicon-m-hand-thumb-up', 'color' => '#0891b2'],
            self::Arrived => ['icon' => 'heroicon-m-user', 'color' => '#7c3aed'],
            self::Completed => ['icon' => 'heroicon-m-check', 'color' => '#16a34a'],
            self::NoShow => ['icon' => 'heroicon-m-user-minus', 'color' => '#dc2626'],
            self::Cancelled => ['icon' => 'heroicon-m-no-symbol', 'color' => '#6b7280'],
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
