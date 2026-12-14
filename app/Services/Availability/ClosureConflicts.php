<?php

namespace App\Services\Availability;

use App\Enums\AppointmentStatus;
use App\Enums\ExceptionType;
use App\Models\Appointment;
use App\Models\ScheduleException;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Appointments still to come that fall into a closure (sick leave, day
 * off). Closing time never touches them by itself: staff see them in the
 * form and move, reassign or cancel them (docs/04-dostupnost.md → Zatvaranje
 * s postojećim terminima; user request 05.12.2026.).
 */
final class ClosureConflicts
{
    /**
     * @param  array{date_from?: mixed, date_until?: mixed, time_from?: mixed, time_until?: mixed, user_id?: mixed, location_id?: mixed}  $closure  form data or a ScheduleException's attributes; user_id may be a list (new exception for several people)
     * @return Collection<int, Appointment>
     */
    public function find(array $closure, ?CarbonImmutable $now = null): Collection
    {
        $from = self::date($closure['date_from'] ?? null);
        $until = self::date($closure['date_until'] ?? null) ?? $from;

        if ($from === null || $until < $from) {
            return new Collection;
        }

        $tz = config('booking.timezone');
        $now ??= CarbonImmutable::now();
        $timeFrom = self::time($closure['time_from'] ?? null);
        $timeUntil = self::time($closure['time_until'] ?? null);
        $rangeStart = CarbonImmutable::parse($from.' 00:00', $tz);
        $rangeEnd = CarbonImmutable::parse($until.' 00:00', $tz)->addDay();

        return Appointment::query()
            ->where(fn (Builder $q) => $q
                ->whereIn('status', [AppointmentStatus::Booked->value, AppointmentStatus::PatientConfirmed->value])
                ->orWhere(fn (Builder $q) => $q
                    ->where('status', AppointmentStatus::PendingVerification->value)
                    ->where('verification_expires_at', '>', $now->utc()->format('Y-m-d H:i:s'))))
            ->where('starts_at', '<', $rangeEnd->utc()->format('Y-m-d H:i:s'))
            ->where('ends_at', '>', $rangeStart->max($now)->utc()->format('Y-m-d H:i:s'))
            ->when(filled($closure['user_id'] ?? null), fn (Builder $q) => $q->whereIn('user_id', (array) $closure['user_id']))
            ->when(filled($closure['location_id'] ?? null), fn (Builder $q) => $q->where('location_id', $closure['location_id']))
            ->orderBy('starts_at')
            ->get()
            ->filter(fn (Appointment $a) => $this->inDailyWindow($a, $from, $until, $timeFrom, $timeUntil, $tz))
            ->values();
    }

    /**
     * @return Collection<int, Appointment>
     */
    public function forException(ScheduleException $exception, ?CarbonImmutable $now = null): Collection
    {
        if ($exception->type !== ExceptionType::Closed) {
            return new Collection;
        }

        return $this->find($exception->only(['date_from', 'date_until', 'time_from', 'time_until', 'user_id', 'location_id']), $now);
    }

    /**
     * "12.12.2026. 09:00 · Horvat M. · Ana · Runjaninova" — one line per
     * appointment for staff (load patient, user and location first).
     */
    public static function describe(Appointment $a): string
    {
        $patient = $a->patient;
        $name = ! $patient || $patient->isAnonymized()
            ? 'Pacijent'
            : trim($patient->last_name.' '.mb_substr((string) $patient->first_name, 0, 1).'.');

        return collect([
            $a->starts_at->setTimezone(config('booking.timezone'))->format('d.m.Y. H:i'),
            $name,
            $a->user?->name,
            $a->location?->name,
        ])->filter()->implode(' · ');
    }

    /** "Bolovanje · 12.12.–14.12.2026. · Ana" for filters and notifications. */
    public static function label(ScheduleException $exception): string
    {
        $from = $exception->date_from->format('d.m.Y.');
        $until = $exception->date_until->format('d.m.Y.');

        return collect([
            $exception->reason,
            $from === $until ? $from : $exception->date_from->format('d.m.').'–'.$until,
            $exception->user?->name ?? 'svi',
            $exception->location?->name,
        ])->filter()->implode(' · ');
    }

    /** Whole-day closure, or the appointment overlaps the hours on one of the closed days. */
    private function inDailyWindow(Appointment $a, string $from, string $until, ?string $timeFrom, ?string $timeUntil, string $tz): bool
    {
        if ($timeFrom === null && $timeUntil === null) {
            return true;
        }

        $start = $a->starts_at->setTimezone($tz);
        $end = $a->ends_at->setTimezone($tz);

        for ($day = $start->startOfDay(); $day->lt($end); $day = $day->addDay()) {
            $date = $day->toDateString();

            if ($date < $from || $date > $until) {
                continue;
            }

            $windowStart = CarbonImmutable::parse($date.' '.($timeFrom ?? '00:00'), $tz);
            $windowEnd = $timeUntil !== null ? CarbonImmutable::parse($date.' '.$timeUntil, $tz) : $day->addDay();

            if ($start->lt($windowEnd) && $end->gt($windowStart)) {
                return true;
            }
        }

        return false;
    }

    private static function date(mixed $value): ?string
    {
        if (blank($value)) {
            return null;
        }

        return $value instanceof DateTimeInterface ? $value->format('Y-m-d') : substr((string) $value, 0, 10);
    }

    private static function time(mixed $value): ?string
    {
        return blank($value) ? null : substr((string) $value, 0, 5);
    }
}
