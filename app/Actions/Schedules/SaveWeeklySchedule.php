<?php

namespace App\Actions\Schedules;

use App\Casts\LocalTime;
use App\Enums\Weekday;
use App\Models\Location;
use App\Models\User;
use App\Models\WorkSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Weekly schedule of one user for one validity period, edited at once
 * (docs/06-admin.md → Raspored). A row covers several weekdays
 * ("pon–pet 08:00–14:00 Centar"); saving replaces every work_schedules row
 * of that user with exactly that period. The overlap rule of
 * docs/03-model-podataka.md is checked against the new rows themselves and
 * against the user's other periods; on any error nothing is changed.
 */
final class SaveWeeklySchedule
{
    /**
     * @param  list<array{weekdays: list<int|string|Weekday>, location_id: int|string, starts_at: string, ends_at: string}>  $rows
     * @param  ?string  $validFrom  "Y-m-d" or null (no limit)
     * @param  ?string  $validUntil  "Y-m-d" or null (no limit)
     * @param  ?array{0: ?string, 1: ?string}  $replacing  the period being edited (null = new period)
     * @param  bool  $endPrevious  open-ended periods starting before $validFrom end the day before it
     * @return int number of work_schedules rows of the period
     *
     * @throws ValidationException errors under "rows" / "valid_until"
     */
    public function __invoke(
        User $user,
        array $rows,
        ?string $validFrom = null,
        ?string $validUntil = null,
        ?array $replacing = null,
        bool $endPrevious = false,
    ): int {
        $validFrom = self::date($validFrom);
        $validUntil = self::date($validUntil);

        if ($validFrom && $validUntil && $validUntil < $validFrom) {
            throw ValidationException::withMessages(['valid_until' => 'Kraj perioda mora biti nakon početka.']);
        }

        $intervals = self::intervals($rows);

        return DB::transaction(function () use ($user, $intervals, $validFrom, $validUntil, $replacing, $endPrevious) {
            if ($replacing !== null) {
                self::period($user->id, self::date($replacing[0]), self::date($replacing[1]))->get()->each->delete();
            }

            if ($endPrevious && $validFrom) {
                $dayBefore = CarbonImmutable::createFromFormat('!Y-m-d', $validFrom)->subDay()->format('Y-m-d');

                WorkSchedule::query()
                    ->where('user_id', $user->id)
                    ->whereNull('valid_until')
                    ->where(fn (Builder $query) => $query->whereNull('valid_from')->orWhere('valid_from', '<', $validFrom))
                    ->get()
                    ->each(fn (WorkSchedule $row) => $row->update(['valid_until' => $dayBefore]));
            }

            $locations = Location::query()->whereKey($intervals->pluck('location_id')->unique())->pluck('name', 'id');

            foreach ($intervals as $interval) {
                $overlap = WorkSchedule::findOverlap(
                    userId: $user->id,
                    weekday: $interval['weekday'],
                    startsAt: $interval['starts_at'],
                    endsAt: $interval['ends_at'],
                    validFrom: $validFrom,
                    validUntil: $validUntil,
                );

                if ($overlap) {
                    throw ValidationException::withMessages(['rows' => sprintf(
                        '%s %s–%s (%s) preklapa se s drugim periodom: %s–%s, %s, %s. Skratite taj period ili uključite "Završi dosadašnji raspored".',
                        $interval['weekday']->getLabel(),
                        substr($interval['starts_at'], 0, 5),
                        substr($interval['ends_at'], 0, 5),
                        $locations[$interval['location_id']] ?? '?',
                        substr($overlap->starts_at, 0, 5),
                        substr($overlap->ends_at, 0, 5),
                        $overlap->location?->name ?? '?',
                        self::periodLabel($overlap->valid_from?->format('Y-m-d'), $overlap->valid_until?->format('Y-m-d')),
                    )]);
                }

                WorkSchedule::query()->create([
                    'user_id' => $user->id,
                    'location_id' => $interval['location_id'],
                    'weekday' => $interval['weekday'],
                    'starts_at' => $interval['starts_at'],
                    'ends_at' => $interval['ends_at'],
                    'valid_from' => $validFrom,
                    'valid_until' => $validUntil,
                ]);
            }

            return $intervals->count();
        });
    }

    /**
     * Rows → one interval per weekday, validated and checked against each other.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return Collection<int, array{weekday: Weekday, location_id: int, starts_at: string, ends_at: string}>
     */
    private static function intervals(array $rows): Collection
    {
        $intervals = collect();

        foreach ($rows as $row) {
            $weekdays = collect($row['weekdays'] ?? [])
                ->map(fn ($day) => $day instanceof Weekday ? $day : Weekday::from((int) $day))
                ->unique()
                ->sortBy(fn (Weekday $day) => $day->value);

            if ($weekdays->isEmpty() || blank($row['location_id'] ?? null) || blank($row['starts_at'] ?? null) || blank($row['ends_at'] ?? null)) {
                throw ValidationException::withMessages(['rows' => 'Nepotpun unos: za svako vrijeme odaberite lokaciju, početak i kraj.']);
            }

            $start = LocalTime::normalize((string) $row['starts_at']);
            $end = LocalTime::normalize((string) $row['ends_at']);

            if ($end <= $start) {
                throw ValidationException::withMessages(['rows' => sprintf(
                    '%s %s–%s: kraj mora biti nakon početka.',
                    $weekdays->first()->getLabel(),
                    substr($start, 0, 5),
                    substr($end, 0, 5),
                )]);
            }

            foreach ($weekdays as $day) {
                $clash = $intervals->first(fn (array $other) => $other['weekday'] === $day
                    && $other['starts_at'] < $end
                    && $other['ends_at'] > $start);

                if ($clash) {
                    throw ValidationException::withMessages(['rows' => sprintf(
                        '%s: %s–%s i %s–%s se preklapaju.',
                        $day->getLabel(),
                        substr($clash['starts_at'], 0, 5),
                        substr($clash['ends_at'], 0, 5),
                        substr($start, 0, 5),
                        substr($end, 0, 5),
                    )]);
                }

                $intervals->push([
                    'weekday' => $day,
                    'location_id' => (int) $row['location_id'],
                    'starts_at' => $start,
                    'ends_at' => $end,
                ]);
            }
        }

        return $intervals;
    }

    /**
     * All rows of a user with exactly this validity period.
     *
     * @return Builder<WorkSchedule>
     */
    public static function period(int $userId, ?string $from, ?string $until): Builder
    {
        return WorkSchedule::query()
            ->where('user_id', $userId)
            ->when($from, fn (Builder $query) => $query->where('valid_from', $from), fn (Builder $query) => $query->whereNull('valid_from'))
            ->when($until, fn (Builder $query) => $query->where('valid_until', $until), fn (Builder $query) => $query->whereNull('valid_until'));
    }

    /**
     * Existing periods of a user: "from|until" => label (newest first).
     *
     * @return array<string, string>
     */
    public static function periods(int $userId): array
    {
        return WorkSchedule::query()
            ->where('user_id', $userId)
            ->select(['valid_from', 'valid_until'])
            ->distinct()
            ->get()
            ->map(fn (WorkSchedule $row) => [$row->valid_from?->format('Y-m-d'), $row->valid_until?->format('Y-m-d')])
            ->sortByDesc(fn (array $p) => $p[0] ?? '0000-00-00')
            ->mapWithKeys(fn (array $p) => [self::periodKey($p[0], $p[1]) => self::periodLabel($p[0], $p[1])])
            ->all();
    }

    /**
     * Rows of a period for the form: same location and time on several
     * days become one row.
     *
     * @return list<array{weekdays: list<int>, location_id: int, starts_at: string, ends_at: string}>
     */
    public static function formRows(int $userId, ?string $from, ?string $until): array
    {
        return self::period($userId, $from, $until)
            ->orderBy('starts_at')
            ->orderBy('weekday')
            ->get()
            ->groupBy(fn (WorkSchedule $row) => $row->location_id.'|'.$row->starts_at.'|'.$row->ends_at)
            ->map(fn (Collection $group) => [
                'weekdays' => $group->map(fn (WorkSchedule $row) => $row->weekday->value)->sort()->values()->all(),
                'location_id' => $group->first()->location_id,
                'starts_at' => substr($group->first()->starts_at, 0, 5),
                'ends_at' => substr($group->first()->ends_at, 0, 5),
            ])
            ->sortBy(fn (array $row) => sprintf('%d|%s', $row['weekdays'][0], $row['starts_at']))
            ->values()
            ->all();
    }

    /**
     * Rows of a period per weekday for the form (1 = Monday … 7 = Sunday).
     *
     * @return array<int, list<array{location_id: int, starts_at: string, ends_at: string}>>
     */
    public static function dayIntervals(int $userId, ?string $from, ?string $until): array
    {
        $days = array_fill_keys(array_map(fn (Weekday $day) => $day->value, Weekday::cases()), []);

        self::period($userId, $from, $until)
            ->orderBy('weekday')
            ->orderBy('starts_at')
            ->get()
            ->each(function (WorkSchedule $row) use (&$days) {
                $days[$row->weekday->value][] = [
                    'location_id' => $row->location_id,
                    'starts_at' => substr($row->starts_at, 0, 5),
                    'ends_at' => substr($row->ends_at, 0, 5),
                ];
            });

        return $days;
    }

    public static function periodKey(?string $from, ?string $until): string
    {
        return ($from ?? '').'|'.($until ?? '');
    }

    /**
     * @return array{0: ?string, 1: ?string}
     */
    public static function parsePeriodKey(string $key): array
    {
        [$from, $until] = array_pad(explode('|', $key, 2), 2, '');

        return [self::date($from), self::date($until)];
    }

    public static function periodLabel(?string $from, ?string $until): string
    {
        $format = fn (string $date) => CarbonImmutable::createFromFormat('!Y-m-d', $date)->format('d.m.Y.');

        return match (true) {
            ! $from && ! $until => 'Stalni raspored (bez ograničenja)',
            $from && ! $until => 'Od '.$format($from),
            ! $from && $until => 'Do '.$format($until),
            default => $format($from).' – '.$format($until),
        };
    }

    private static function date(mixed $value): ?string
    {
        return blank($value) ? null : substr((string) $value, 0, 10);
    }
}
