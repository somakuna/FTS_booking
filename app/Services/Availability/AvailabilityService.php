<?php

namespace App\Services\Availability;

use App\Enums\ExceptionType;
use App\Models\Appointment;
use App\Models\Location;
use App\Models\ScheduleException;
use App\Models\Service;
use App\Models\User;
use App\Models\WorkSchedule;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * The only place that computes free time (CLAUDE.md rule 3).
 * Algorithm: docs/04-dostupnost.md → "Algoritam slobodnih termina".
 *
 * All scheduling is done in config('booking.timezone'); intervals are kept on
 * the absolute time line (IntervalSet), so DST changes need no special cases.
 *
 * Optional $trace callbacks receive human-readable lines (Croatian, no PII)
 * for `booking:diagnose`.
 */
final class AvailabilityService
{
    public const VERSION_KEY = 'availability:version';

    private const DAYS_CACHE_SECONDS = 60;

    /** Safety limit for a single slots() call. */
    private const MAX_RANGE_DAYS = 400;

    public function __construct(private OnlineBookingGate $gate) {}

    /**
     * Invalidates cached availableDays(); called on every relevant change.
     */
    public static function bumpVersion(): void
    {
        Cache::forever(self::VERSION_KEY, uniqid('', true));
    }

    /**
     * Free slots between two local dates (inclusive).
     *
     * $public = true applies the online switch and booking rules (notice,
     * horizon); staff ($public = false) only get schedule + occupancy.
     * $durationMinutes: a length set by hand in the manual booking form.
     *
     * @param  (Closure(string): void)|null  $trace
     * @return Collection<int, Slot> sorted by start
     */
    public function slots(
        Service $service,
        Location $location,
        CarbonImmutable|string $from,
        CarbonImmutable|string $until,
        ?User $user = null,
        bool $public = true,
        ?CarbonImmutable $now = null,
        ?Closure $trace = null,
        ?int $durationMinutes = null,
    ): Collection {
        $now ??= CarbonImmutable::now();
        $trace ??= static function (string $line): void {};
        $tz = $this->tz();
        $policy = BookingPolicy::for($service);

        $firstDate = $this->dateString($from);
        $lastDate = $this->dateString($until);
        $today = $now->setTimezone($tz)->toDateString();

        if ($firstDate < $today) {
            $firstDate = $today;
        }

        if ($public) {
            $horizon = $policy->lastBookableDate($now);

            if ($lastDate > $horizon) {
                $trace("Pravilo: najviše {$policy->maxBookingDays()} dana unaprijed — zadnji dan za rezervaciju je {$horizon}.");
                $lastDate = $horizon;
            }
        }

        if ($lastDate < $firstDate) {
            $trace('Nema dana u traženom rasponu (prošlost ili izvan horizonta).');

            return collect();
        }

        if (CarbonImmutable::parse($firstDate)->diffInDays(CarbonImmutable::parse($lastDate)) > self::MAX_RANGE_DAYS) {
            throw new \InvalidArgumentException('Date range too large.');
        }

        $candidates = $this->candidates($service, $location, $user, $public, $now, $trace);

        if ($candidates->isEmpty()) {
            return collect();
        }

        $earliest = $public ? $policy->earliestStart($now) : $now;

        if ($public && $policy->minBookingNotice() > 0) {
            $trace("Pravilo: najava najmanje {$policy->minBookingNotice()} h — najraniji početak {$earliest->setTimezone($tz)->format('d.m.Y. H:i')}.");
        }

        /** @var array<int, list<int>> $byStart timestamp => user ids */
        $byStart = [];

        $contexts = $this->loadContexts($candidates, $location, $firstDate, $lastDate, null, $now);

        foreach ($candidates as $candidate) {
            $context = $contexts[$candidate->id];

            foreach ($this->dates($firstDate, $lastDate) as $date) {
                if ($this->dailyLimitReached($context, $service, $date, $trace, $candidate)) {
                    continue;
                }

                $free = $this->freeIntervalsFromContext($context, $date, $trace, $candidate);

                foreach ($this->startsOnDate($date, $free, $service, $policy->slotStep(), $durationMinutes) as $ts) {
                    if ($ts < $earliest->getTimestamp()) {
                        continue;
                    }

                    $byStart[$ts][] = $candidate->id;
                }
            }
        }

        ksort($byStart);

        $slots = collect($byStart)
            ->map(fn (array $userIds, int $ts) => new Slot(CarbonImmutable::createFromTimestamp($ts, $tz), $userIds))
            ->values();

        $trace("Ukupno slobodnih termina: {$slots->count()}.");

        return $slots;
    }

    /**
     * Local dates ("Y-m-d") in a month with at least one public slot.
     * Cached for 60 s; the key includes a version bumped on every change.
     *
     * @return list<string>
     */
    public function availableDays(Service $service, Location $location, int $year, int $month, ?CarbonImmutable $now = null): array
    {
        $version = Cache::get(self::VERSION_KEY, '0');
        $key = sprintf('availability:days:%s:%d:%d:%04d-%02d', $version, $service->id, $location->id, $year, $month);

        return Cache::remember($key, self::DAYS_CACHE_SECONDS, function () use ($service, $location, $year, $month, $now) {
            $first = CarbonImmutable::create($year, $month, 1, 0, 0, 0, $this->tz());

            return $this->slots($service, $location, $first, $first->endOfMonth(), public: true, now: $now)
                ->map(fn (Slot $slot) => $slot->start->toDateString())
                ->unique()
                ->values()
                ->all();
        });
    }

    /**
     * Re-check before writing (CreateAppointment / MoveAppointment /
     * ChangeAppointmentEnd). With $enforcePolicy the public rules, the online
     * switch and the slot grid apply; without it only assignment, schedule
     * and occupancy count. $durationMinutes: the appointment's own length
     * when staff set it by hand (null = the service's).
     */
    public function isSlotFree(
        User $user,
        Location $location,
        Service $service,
        CarbonImmutable $start,
        bool $enforcePolicy = true,
        ?int $ignoreAppointmentId = null,
        ?CarbonImmutable $now = null,
        ?Closure $trace = null,
        ?int $durationMinutes = null,
    ): bool {
        $now ??= CarbonImmutable::now();
        $trace ??= static function (string $line): void {};
        $policy = BookingPolicy::for($service);
        $local = $start->setTimezone($this->tz());
        $date = $local->toDateString();

        if (! $this->isEligible($user, $service, $location, $enforcePolicy, $now, $trace)) {
            return false;
        }

        if ($enforcePolicy) {
            if ($start->lt($policy->earliestStart($now))) {
                $trace('Termin je prekasno za online rezervaciju (minimalna najava).');

                return false;
            }

            if ($date > $policy->lastBookableDate($now)) {
                $trace('Termin je predaleko unaprijed (horizont).');

                return false;
            }

            $minuteOfDay = (int) $local->format('G') * 60 + (int) $local->format('i');

            if ($local->second !== 0 || $minuteOfDay % $policy->slotStep() !== 0) {
                $trace('Početak nije poravnat s korakom termina.');

                return false;
            }
        }

        $context = $this->loadContext($user, $location, $date, $date, $ignoreAppointmentId, $now);

        if ($this->dailyLimitReached($context, $service, $date, $trace, $user)) {
            return false;
        }

        $free = $this->freeIntervalsFromContext($context, $date, $trace, $user);

        $ts = $start->getTimestamp();

        return $free->fits(
            $ts - $service->buffer_before_minutes * 60,
            $ts + (($durationMinutes ?? $service->duration_minutes) + $service->buffer_after_minutes) * 60,
        );
    }

    /**
     * Free time of one user at one location on one local date.
     */
    public function freeIntervals(User $user, Location $location, string $date, ?int $ignoreAppointmentId = null, ?CarbonImmutable $now = null, ?Closure $trace = null): IntervalSet
    {
        $context = $this->loadContext($user, $location, $date, $date, $ignoreAppointmentId, $now ?? CarbonImmutable::now());

        return $this->freeIntervalsFromContext($context, $date, $trace ?? static function (string $line): void {}, $user);
    }

    /**
     * Working hours per user and location (schedule + extra hours − closures,
     * appointments NOT subtracted), for the calendar background. 3 queries,
     * 2 when the caller already has the locations.
     *
     * @param  Collection<int, User>  $users
     * @param  Collection<int, Location>|null  $knownLocations  all locations, if already loaded
     * @return list<array{user_id: int, location: Location, start: CarbonImmutable, end: CarbonImmutable}>
     */
    public function workingHours(Collection $users, string $firstDate, string $lastDate, ?Collection $knownLocations = null): array
    {
        if ($users->isEmpty() || $lastDate < $firstDate) {
            return [];
        }

        $tz = $this->tz();
        $ids = $users->pluck('id')->all();
        $schedules = WorkSchedule::query()->whereIn('user_id', $ids)->get();
        $exceptions = ScheduleException::query()
            ->where('date_from', '<=', $lastDate)
            ->where('date_until', '>=', $firstDate)
            ->where(fn ($q) => $q->whereNull('user_id')->orWhereIn('user_id', $ids))
            ->get();
        $locationIds = $schedules->pluck('location_id')->merge($exceptions->where('type', ExceptionType::ExtraOpen)->pluck('location_id'))
            ->map(fn ($id) => (int) $id)->unique()->all();
        $locations = $knownLocations !== null
            ? $knownLocations->filter(fn (Location $l) => in_array($l->id, $locationIds, true))->values()
            : Location::query()->whereKey($locationIds)->get();
        $noTrace = static function (string $line): void {};
        $hours = [];

        foreach ($users as $user) {
            foreach ($locations as $location) {
                // extra_open always has user and location; closed may be null = all.
                $context = [
                    'location' => $location,
                    'schedules' => $schedules->filter(fn (WorkSchedule $s) => (int) $s->user_id === $user->id && (int) $s->location_id === $location->id),
                    'exceptions' => $exceptions->filter(fn (ScheduleException $e) => ($e->user_id === null || (int) $e->user_id === $user->id)
                        && ($e->location_id === null || (int) $e->location_id === $location->id)),
                    'busy' => new EloquentCollection,
                ];

                if ($context['schedules']->isEmpty() && $context['exceptions']->where('type', ExceptionType::ExtraOpen)->isEmpty()) {
                    continue;
                }

                foreach ($this->dates($firstDate, $lastDate) as $date) {
                    foreach ($this->freeIntervalsFromContext($context, $date, $noTrace, $user)->toCarbon($tz) as [$start, $end]) {
                        $hours[] = ['user_id' => $user->id, 'location' => $location, 'start' => $start, 'end' => $end];
                    }
                }
            }
        }

        return $hours;
    }

    /**
     * Users who may get this service at this location.
     *
     * @param  Closure(string): void  $trace
     * @return Collection<int, User>
     */
    public function candidates(Service $service, Location $location, ?User $only, bool $public, CarbonImmutable $now, Closure $trace): Collection
    {
        if ($public && ! $this->gate->isGloballyOpen($now)) {
            $trace('Online naručivanje je globalno isključeno ili pauzirano (Opće postavke).');

            return collect();
        }

        if ($public && ! $service->is_active) {
            $trace("Usluga \"{$service->name}\" nije aktivna.");

            return collect();
        }

        if ($public && ! $service->online_booking_enabled) {
            $trace("Usluga \"{$service->name}\" se ne nudi online (samo ručni unos osoblja).");

            return collect();
        }

        if ($public && ! $this->gate->isLocationOpen($location, $now)) {
            $trace("Lokacija \"{$location->name}\" nije aktivna ili joj je online naručivanje isključeno/pauzirano.");

            return collect();
        }

        if (! $location->services()->whereKey($service->id)->exists()) {
            $trace("Lokacija \"{$location->name}\" nema uslugu \"{$service->name}\".");

            return collect();
        }

        $users = $service->users()
            ->where('is_active', true)
            ->when($only, fn ($q) => $q->whereKey($only->id))
            ->orderBy('users.id')
            ->get();

        if ($users->isEmpty()) {
            $trace($only
                ? "Korisnik #{$only->id} nije aktivan ili nema uslugu \"{$service->name}\"."
                : "Nijedan aktivni korisnik nema uslugu \"{$service->name}\".");

            return collect();
        }

        if ($public) {
            $users = $users->filter(function (User $user) use ($now, $trace) {
                $open = $this->gate->isUserOpen($user, $now);

                if (! $open) {
                    $trace("Korisnik {$user->name}: online naručivanje isključeno ili pauzirano.");
                }

                return $open;
            })->values();
        }

        $trace('Kandidati: '.($users->isEmpty() ? '—' : $users->pluck('name')->implode(', ')).'.');

        return $users;
    }

    /**
     * @param  Closure(string): void  $trace
     */
    private function isEligible(User $user, Service $service, Location $location, bool $public, CarbonImmutable $now, Closure $trace): bool
    {
        if (! $user->is_active || $user->trashed()) {
            $trace("Korisnik #{$user->id} nije aktivan.");

            return false;
        }

        return $this->candidates($service, $location, $user, $public, $now, $trace)->isNotEmpty();
    }

    /**
     * Everything needed for one user/location over a date range.
     *
     * @return array{location: Location, schedules: Collection<int, WorkSchedule>, exceptions: Collection<int, ScheduleException>, busy: Collection<int, Appointment>}
     */
    private function loadContext(User $user, Location $location, string $firstDate, string $lastDate, ?int $ignoreAppointmentId, CarbonImmutable $now): array
    {
        return $this->loadContexts(collect([$user]), $location, $firstDate, $lastDate, $ignoreAppointmentId, $now)[$user->id];
    }

    /**
     * Contexts for several users at once: 3 queries in total, not 3 per user.
     *
     * @param  Collection<int, User>  $users
     * @return array<int, array{location: Location, schedules: Collection<int, WorkSchedule>, exceptions: Collection<int, ScheduleException>, busy: Collection<int, Appointment>}>
     */
    private function loadContexts(Collection $users, Location $location, string $firstDate, string $lastDate, ?int $ignoreAppointmentId, CarbonImmutable $now): array
    {
        $tz = $this->tz();
        $rangeStart = CarbonImmutable::parse($firstDate.' 00:00', $tz);
        $rangeEnd = CarbonImmutable::parse($lastDate.' 00:00', $tz)->addDay();
        $ids = $users->pluck('id')->all();

        $schedules = WorkSchedule::query()
            ->whereIn('user_id', $ids)
            ->where('location_id', $location->id)
            ->get()
            ->groupBy('user_id');

        // Closed: for everyone or one of these users, here or everywhere;
        // extra_open: always one user at this location.
        $exceptions = ScheduleException::query()
            ->where('date_from', '<=', $lastDate)
            ->where('date_until', '>=', $firstDate)
            ->where(fn ($q) => $q
                ->where(fn ($q) => $q->where('type', ExceptionType::Closed->value)
                    ->where(fn ($q) => $q->whereNull('user_id')->orWhereIn('user_id', $ids))
                    ->where(fn ($q) => $q->whereNull('location_id')->orWhere('location_id', $location->id)))
                ->orWhere(fn ($q) => $q->where('type', ExceptionType::ExtraOpen->value)
                    ->whereIn('user_id', $ids)
                    ->where('location_id', $location->id)))
            ->get();

        // Occupancy counts on ALL locations: a person can't be in two places.
        $busy = Appointment::query()
            ->whereIn('user_id', $ids)
            ->occupying($now)
            ->blockingBetween($rangeStart, $rangeEnd)
            ->when($ignoreAppointmentId, fn ($q) => $q->whereKeyNot($ignoreAppointmentId))
            ->with('location:id,name')
            ->get(['id', 'user_id', 'location_id', 'service_id', 'starts_at', 'blocked_from', 'blocked_until', 'status'])
            ->groupBy('user_id');

        $contexts = [];

        foreach ($ids as $id) {
            $contexts[$id] = [
                'location' => $location,
                'schedules' => $schedules->get($id, new EloquentCollection),
                'exceptions' => $exceptions->filter(fn (ScheduleException $e) => $e->user_id === null || (int) $e->user_id === $id)->values(),
                'busy' => $busy->get($id, new EloquentCollection),
            ];
        }

        return $contexts;
    }

    /**
     * Steps 1–4 of the algorithm for one date.
     *
     * @param  array{location: Location, schedules: Collection<int, WorkSchedule>, exceptions: Collection<int, ScheduleException>, busy: Collection<int, Appointment>}  $context
     * @param  Closure(string): void  $trace
     */
    private function freeIntervalsFromContext(array $context, string $date, Closure $trace, User $user): IntervalSet
    {
        $tz = $this->tz();
        $day = CarbonImmutable::parse($date.' 00:00', $tz);
        $prefix = "{$user->name}, {$day->format('d.m.Y.')}:";

        // 1. Weekly schedule valid on this date.
        $free = IntervalSet::empty();

        foreach ($context['schedules'] as $schedule) {
            $validFrom = $schedule->valid_from?->toDateString();
            $validUntil = $schedule->valid_until?->toDateString();

            if ($schedule->weekday->value !== $day->dayOfWeekIso
                || ($validFrom !== null && $validFrom > $date)
                || ($validUntil !== null && $validUntil < $date)) {
                continue;
            }

            $free = $free->add($this->at($date, $schedule->starts_at), $this->at($date, $schedule->ends_at));
        }

        $trace("{$prefix} raspored na lokaciji \"{$context['location']->name}\": {$free->describe($tz)}");

        $onDate = $context['exceptions']->filter(
            fn (ScheduleException $e) => $e->date_from->toDateString() <= $date && $e->date_until->toDateString() >= $date
        );

        // 2. + extra opening hours.
        foreach ($onDate->where('type', ExceptionType::ExtraOpen) as $extra) {
            $free = $free->add($this->at($date, $extra->time_from), $this->at($date, $extra->time_until));
            $trace("{$prefix} + dodatno radno vrijeme ({$extra->reason}): ".substr($extra->time_from, 0, 5).'–'.substr($extra->time_until, 0, 5));
        }

        // 3. − closures that concern this user and location.
        foreach ($onDate->where('type', ExceptionType::Closed) as $closed) {
            if ($closed->isWholeDay()) {
                $free = $free->subtract($day, $day->addDay());
                $trace("{$prefix} − zatvoreno cijeli dan ({$closed->reason})");
            } else {
                $free = $free->subtract($this->at($date, $closed->time_from), $this->at($date, $closed->time_until));
                $trace("{$prefix} − zatvoreno ".substr($closed->time_from, 0, 5).'–'.substr($closed->time_until, 0, 5)." ({$closed->reason})");
            }
        }

        // 4. − occupied time on all locations.
        $dayEnd = $day->addDay();

        foreach ($context['busy'] as $appointment) {
            if ($appointment->blocked_until->lte($day) || $appointment->blocked_from->gte($dayEnd)) {
                continue;
            }

            $free = $free->subtract($appointment->blocked_from, $appointment->blocked_until);
            $trace(sprintf(
                '%s − zauzeto %s–%s (%s, %s)',
                $prefix,
                $appointment->blocked_from->setTimezone($tz)->format('H:i'),
                $appointment->blocked_until->setTimezone($tz)->format('H:i'),
                $appointment->status->getLabel(),
                $appointment->location?->name ?? '?',
            ));
        }

        $trace("{$prefix} slobodno: {$free->describe($tz)}");

        return $free;
    }

    /**
     * Service limit per staff member and local day (services.max_per_day),
     * counted on all locations like occupancy. Staff can still book over it
     * with a manual time (outside_policy).
     *
     * @param  array{busy: Collection<int, Appointment>}  $context
     * @param  Closure(string): void  $trace
     */
    private function dailyLimitReached(array $context, Service $service, string $date, Closure $trace, User $user): bool
    {
        if ($service->max_per_day === null) {
            return false;
        }

        $tz = $this->tz();
        $count = $context['busy']
            ->filter(fn (Appointment $a) => (int) $a->service_id === $service->id && $a->starts_at->setTimezone($tz)->toDateString() === $date)
            ->count();

        if ($count < $service->max_per_day) {
            return false;
        }

        $day = CarbonImmutable::parse($date, $tz)->format('d.m.Y.');
        $trace("{$user->name}, {$day}: dosegnut dnevni limit usluge \"{$service->name}\" ({$count}/{$service->max_per_day}).");

        return true;
    }

    /**
     * Step 5: starts aligned to the step from local midnight whose blocked
     * interval [S − buffer_before, S + duration + buffer_after) fits.
     *
     * @return list<int> timestamps
     */
    private function startsOnDate(string $date, IntervalSet $free, Service $service, int $step, ?int $durationMinutes = null): array
    {
        if ($free->isEmpty()) {
            return [];
        }

        $before = $service->buffer_before_minutes * 60;
        $after = (($durationMinutes ?? $service->duration_minutes) + $service->buffer_after_minutes) * 60;
        $starts = [];

        for ($minute = 0; $minute < 24 * 60; $minute += $step) {
            $wallClock = sprintf('%02d:%02d', intdiv($minute, 60), $minute % 60);
            $start = CarbonImmutable::createFromFormat('Y-m-d H:i', "{$date} {$wallClock}", $this->tz());

            // Skip wall-clock times that don't exist (spring-forward gap).
            if ($start->format('H:i') !== $wallClock) {
                continue;
            }

            $ts = $start->getTimestamp();

            if ($free->fits($ts - $before, $ts + $after)) {
                $starts[] = $ts;
            }
        }

        return $starts;
    }

    /** A local wall-clock time on a local date ("24:00:00" = next midnight). */
    private function at(string $date, string $time): CarbonImmutable
    {
        if (str_starts_with($time, '24:')) {
            return CarbonImmutable::parse($date.' 00:00', $this->tz())->addDay();
        }

        return CarbonImmutable::createFromFormat('Y-m-d H:i:s', "{$date} {$time}", $this->tz());
    }

    /**
     * @return iterable<string>
     */
    private function dates(string $first, string $last): iterable
    {
        for ($d = CarbonImmutable::parse($first); $d->toDateString() <= $last; $d = $d->addDay()) {
            yield $d->toDateString();
        }
    }

    private function dateString(CarbonImmutable|string $date): string
    {
        return $date instanceof CarbonImmutable
            ? $date->setTimezone($this->tz())->toDateString()
            : CarbonImmutable::parse($date)->toDateString();
    }

    private function tz(): string
    {
        return config('booking.timezone');
    }
}
