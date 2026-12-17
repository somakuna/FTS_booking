<?php

namespace App\Actions\Appointments;

use App\Enums\AppointmentStatus;
use App\Filament\Resources\Appointments\AppointmentResource;
use App\Models\Appointment;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification;

/**
 * Bell for the staff member an appointment is assigned to when someone else
 * in the admin marks it "Potvrdio dolazak" or cancels it (user request
 * 17.12.2026., docs/06-admin.md → Obavijesti). Clicking it on one's own
 * appointment rings nothing. Stored unencrypted in `notifications`, so no
 * patient data and no cancellation reason (CLAUDE.md rule 7): who, service,
 * time, link.
 */
final class NotifyStaffOfStatusChange
{
    private const TITLES = [
        AppointmentStatus::PatientConfirmed->value => ['Pacijent potvrdio dolazak', 'heroicon-o-hand-thumb-up', 'info'],
        AppointmentStatus::Cancelled->value => ['Termin je otkazan', 'heroicon-o-x-circle', 'danger'],
    ];

    public function __invoke(Appointment $appointment, AppointmentStatus $to, ?User $by): bool
    {
        $appointment->loadMissing(['user', 'service']);
        $staff = $appointment->user;

        if (! isset(self::TITLES[$to->value]) || $by === null || ! $staff?->is_active || $staff->is($by)) {
            return false;
        }

        [$title, $icon, $color] = self::TITLES[$to->value];
        $when = $appointment->starts_at->setTimezone(config('booking.timezone'))->format('d.m.Y. H:i');

        Notification::make()
            ->title($title)
            ->body(collect([$by->name, 'termin '.$when, $appointment->service?->name])->filter()->implode(' · '))
            ->icon($icon)
            ->iconColor($color)
            ->actions([
                Action::make('open')
                    ->label('Otvori')
                    ->url(AppointmentResource::getUrl('view', ['record' => $appointment], panel: 'admin'))
                    ->markAsRead(),
            ])
            ->sendToDatabase($staff);

        return true;
    }
}
