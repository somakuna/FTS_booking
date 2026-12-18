<?php

namespace App\Actions\Appointments;

use App\Enums\AppointmentStatus;
use App\Filament\Resources\Appointments\AppointmentResource;
use App\Models\Appointment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Support\Collection;

/**
 * Bell for a staff member when someone else in the admin books an
 * appointment for them, moves it, gives it to someone else (or them),
 * changes its end, confirms, cancels or restores it (user requests 17. and
 * 18.12.2026., docs/06-admin.md → Obavijesti).
 * Nothing rings for one's own changes or for inactive staff. Stored
 * unencrypted in `notifications`, so no patient data (CLAUDE.md rule 7):
 * who, time, service, location, colleague, link.
 */
final class NotifyStaffOfAppointmentChange
{
    /** Status changes that ring (user requests 17. and 18.12.2026.); "Vrati na …" is an undo and never rings. */
    private const STATUS_TITLES = [
        AppointmentStatus::PatientConfirmed->value => ['Pacijent potvrdio dolazak', 'heroicon-o-hand-thumb-up', 'info'],
        AppointmentStatus::Cancelled->value => ['Termin je otkazan', 'heroicon-o-x-circle', 'danger'],
    ];

    /** "Potvrdio dolazak", "Otkaži" (no reason in the bell) and "Vrati termin" clicked by someone else. */
    public function statusChanged(Appointment $appointment, AppointmentStatus $from, AppointmentStatus $to, ?User $by): bool
    {
        $restored = $from === AppointmentStatus::Cancelled && $to === AppointmentStatus::Booked;
        [$title, $icon, $color] = $restored
            ? ['Otkazani termin je vraćen', 'heroicon-o-arrow-uturn-left', 'success']
            : (self::STATUS_TITLES[$to->value] ?? [null, null, null]);

        if ($title === null) {
            return false;
        }

        $appointment->loadMissing(['user', 'service']);

        return $this->send($appointment->user, $by, $title, $icon, $color,
            ['termin '.self::when($appointment->starts_at), $appointment->service?->name],
            self::url($appointment),
        );
    }

    /** Manual booking, or the appointment was given to them. */
    public function assigned(Appointment $appointment, ?User $by, ?User $previousStaff = null): bool
    {
        $appointment->loadMissing(['user', 'service', 'location']);

        return $this->send($appointment->user, $by,
            $previousStaff ? 'Preuzet termin' : 'Novi termin',
            $previousStaff ? 'heroicon-o-arrow-down-tray' : 'heroicon-o-calendar-days',
            'success',
            ['termin '.self::when($appointment->starts_at), $appointment->service?->name, $appointment->location?->name, $previousStaff ? 'prije: '.$previousStaff->name : null],
            self::url($appointment),
        );
    }

    /** The appointment went from them to someone else (possibly also at another time). */
    public function reassignedAway(Appointment $appointment, User $previousStaff, CarbonImmutable $previousStart, ?User $by): bool
    {
        $appointment->loadMissing(['user', 'service']);

        return $this->send($previousStaff, $by, 'Termin je prebačen drugom djelatniku', 'heroicon-o-arrow-up-tray', 'warning',
            ['termin '.self::when($previousStart), $appointment->service?->name, 'sada: '.$appointment->user?->name],
            self::url($appointment),
        );
    }

    /** Same staff member, other time or location. */
    public function moved(Appointment $appointment, CarbonImmutable $previousStart, ?User $by): bool
    {
        $appointment->loadMissing(['user', 'service', 'location']);

        return $this->send($appointment->user, $by, 'Termin je premješten', 'heroicon-o-arrows-right-left', 'warning',
            ['termin '.self::when($previousStart).' → '.self::when($appointment->starts_at), $appointment->service?->name, $appointment->location?->name],
            self::url($appointment),
        );
    }

    public function endChanged(Appointment $appointment, CarbonImmutable $previousEnd, ?User $by): bool
    {
        $appointment->loadMissing(['user', 'service']);
        $tz = config('booking.timezone');

        return $this->send($appointment->user, $by, 'Promijenjen kraj termina', 'heroicon-o-clock', 'info',
            ['termin '.self::when($appointment->starts_at), 'kraj '.$previousEnd->setTimezone($tz)->format('H:i').' → '.$appointment->ends_at->setTimezone($tz)->format('H:i'), $appointment->service?->name],
            self::url($appointment),
        );
    }

    /**
     * "Promijeni djelatnika" on many appointments (e.g. someone is ill): one
     * bell per person instead of one per appointment; a single appointment
     * rings like the one-by-one action.
     *
     * @param  Collection<int, array{0: Appointment, 1: User}>  $moves  appointment (already moved) + its previous staff member
     */
    public function bulkReassigned(Collection $moves, User $to, ?User $by): void
    {
        if ($moves->count() === 1) {
            [$appointment, $previous] = $moves->first();
            $this->assigned($appointment, $by, $previous);
            $this->reassignedAway($appointment, $previous, $appointment->starts_at, $by);

            return;
        }

        $list = AppointmentResource::getUrl('index', panel: 'admin');

        $this->send($to, $by, 'Preuzeto termina: '.$moves->count(), 'heroicon-o-arrow-down-tray', 'success',
            [self::span($moves), 'prije: '.$moves->map(fn ($m) => $m[1]->name)->unique()->sort()->implode(', ')],
            $list,
        );

        foreach ($moves->groupBy(fn ($m) => $m[1]->id) as $own) {
            if ($own->count() === 1) {
                [$appointment, $previous] = $own->first();
                $this->reassignedAway($appointment, $previous, $appointment->starts_at, $by);

                continue;
            }

            $this->send($own->first()[1], $by, 'Termini prebačeni drugom djelatniku: '.$own->count(), 'heroicon-o-arrow-up-tray', 'warning',
                [self::span($own), 'sada: '.$to->name],
                $list,
            );
        }
    }

    /** @param  list<string|null>  $parts */
    private function send(?User $staff, ?User $by, string $title, string $icon, string $color, array $parts, string $url): bool
    {
        if ($by === null || ! $staff?->is_active || $staff->is($by)) {
            return false;
        }

        Notification::make()
            ->title($title)
            ->body(collect([$by->name, ...$parts])->filter()->implode(' · '))
            ->icon($icon)
            ->iconColor($color)
            ->actions([
                Action::make('open')
                    ->label('Otvori')
                    ->url($url)
                    ->markAsRead(),
            ])
            ->sendToDatabase($staff);

        return true;
    }

    private static function when(CarbonImmutable $at): string
    {
        return $at->setTimezone(config('booking.timezone'))->format('d.m.Y. H:i');
    }

    /** "01.03.2027. – 05.03.2027." (or one date) of the moved appointments. */
    private static function span(Collection $moves): string
    {
        $dates = $moves->map(fn ($m) => $m[0]->starts_at->setTimezone(config('booking.timezone')))->sort()->values();
        [$first, $last] = [$dates->first()->format('d.m.Y.'), $dates->last()->format('d.m.Y.')];

        return $first === $last ? $first : $first.' – '.$last;
    }

    private static function url(Appointment $appointment): string
    {
        return AppointmentResource::getUrl('view', ['record' => $appointment], panel: 'admin');
    }
}
