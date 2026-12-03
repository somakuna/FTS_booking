<?php

namespace App\Actions\Appointments;

use App\Filament\Resources\Appointments\AppointmentResource;
use App\Models\Appointment;
use Filament\Actions\Action;
use Filament\Notifications\Notification;

/**
 * Bell in the admin for the staff member a verified online booking was
 * assigned to (docs/06-admin.md → Obavijesti). Independent of the
 * `notify_new_booking` mail toggle. Stored unencrypted in `notifications`,
 * so no patient data (CLAUDE.md rule 7): service, location, time, link.
 */
final class NotifyStaffOfOnlineBooking
{
    public function __invoke(Appointment $appointment): bool
    {
        $appointment->loadMissing(['user', 'service', 'location']);
        $staff = $appointment->user;

        if (! $staff?->is_active) {
            return false;
        }

        $when = $appointment->starts_at->setTimezone(config('booking.timezone'))->format('d.m.Y. H:i');

        Notification::make()
            ->title('Nova online rezervacija')
            ->body(collect([$appointment->service?->name, $appointment->location?->name, $when])->filter()->implode(' · '))
            ->icon('heroicon-o-calendar-days')
            ->iconColor('success')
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
