<?php

namespace App\Filament\Widgets\Concerns;

use App\Enums\ExceptionType;
use App\Models\ScheduleException;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Guava\Calendar\ValueObjects\CalendarEvent;
use Guava\Calendar\ValueObjects\FetchInfo;
use Illuminate\Support\Collection;

/**
 * Closed time (holidays, leave, closed location) as a hatched background
 * with the reason, so a closed day is visible at a glance (user request
 * 14.12.2026., docs/06-admin.md → Kalendar). Columns per calendar:
 * closureColumns(). Overlapping closures in one column become one block
 * with all reasons ("Zatvoreno · Božić, Zimski GO"), so labels and
 * hatching never stack.
 */
trait ShowsClosures
{
    /**
     * @return Collection<int, CalendarEvent>
     */
    protected function closureEvents(FetchInfo $info): Collection
    {
        $tz = config('booking.timezone');
        $first = $info->start->setTimezone($tz)->toDateString();
        $last = $info->end->setTimezone($tz)->subSecond()->toDateString();

        $exceptions = ScheduleException::query()
            ->with('location')
            ->where('type', ExceptionType::Closed->value)
            ->where('date_from', '<=', $last)
            ->where('date_until', '>=', $first)
            ->orderBy('date_from')
            ->orderBy('id')
            ->get();

        // [day][column] => list of [start, end, reason]
        $parts = [];

        foreach ($exceptions as $e) {
            $columns = $this->closureColumns($e);
            $from = max($e->date_from->format('Y-m-d'), $first);
            $until = min($e->date_until->format('Y-m-d'), $last);

            foreach ($columns === [] ? [] : CarbonPeriod::create($from, $until) as $day) {
                $day = $day->format('Y-m-d');
                $part = [
                    CarbonImmutable::parse($day.' '.($e->time_from ?? '00:00'), $tz),
                    $e->time_until !== null ? CarbonImmutable::parse($day.' '.$e->time_until, $tz) : CarbonImmutable::parse($day, $tz)->addDay(),
                    $e->reason.($e->location && $this->showsLocation() ? ' · '.$e->location->name : ''),
                ];

                foreach ($columns as $column) {
                    $parts[$day][$column][] = $part;
                }
            }
        }

        // Same block in several columns = one event over those columns.
        $blocks = [];

        foreach ($parts as $columns) {
            foreach ($columns as $column => $list) {
                foreach (self::mergeOverlapping($list) as [$start, $end, $reasons]) {
                    $label = 'Zatvoreno · '.implode(', ', array_unique($reasons));
                    $key = $start->getTimestamp().'|'.$end->getTimestamp().'|'.$label;
                    $blocks[$key] ??= ['start' => $start, 'end' => $end, 'label' => $label, 'columns' => []];
                    $blocks[$key]['columns'][] = $column;
                }
            }
        }

        return collect($blocks)
            ->map(fn (array $b) => self::closureEvent($b['start'], $b['end'], $b['label'], $b['columns']))
            ->values();
    }

    /**
     * Columns (resource ids) a closure covers; [] = not shown here.
     * Staff calendars: everyone's closure in every column, a personal one
     * in that person's column.
     *
     * @return list<int|string>
     */
    protected function closureColumns(ScheduleException $e): array
    {
        $ids = $this->columnIds();

        return $e->user_id === null ? $ids : array_values(array_intersect($ids, [$e->user_id]));
    }

    /**
     * Overlapping intervals of one column and day joined, reasons kept.
     *
     * @param  list<array{0: CarbonImmutable, 1: CarbonImmutable, 2: string}>  $parts
     * @return list<array{0: CarbonImmutable, 1: CarbonImmutable, 2: list<string>}>
     */
    private static function mergeOverlapping(array $parts): array
    {
        usort($parts, fn (array $a, array $b) => $a[0] <=> $b[0]);
        $merged = [];

        foreach ($parts as [$start, $end, $reason]) {
            $last = array_key_last($merged);

            if ($last !== null && $start < $merged[$last][1]) {
                $merged[$last][1] = max($merged[$last][1], $end);
                $merged[$last][2][] = $reason;
            } else {
                $merged[] = [$start, $end, [$reason]];
            }
        }

        return $merged;
    }

    /**
     * @param  list<int|string>  $columns
     */
    private static function closureEvent(CarbonImmutable $start, CarbonImmutable $end, string $label, array $columns): CalendarEvent
    {
        return CalendarEvent::make()
            ->title($label)
            ->start($start)
            ->end($end)
            ->resourceIds($columns)
            ->displayBackground()
            ->backgroundColor('rgb(220 38 38 / 0.08)')
            ->classNames(['fts-closed'])
            ->extendedProp('closed', $label);
    }
}
