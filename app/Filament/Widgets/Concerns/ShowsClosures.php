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
 * closureColumns().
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

        return ScheduleException::query()
            ->with('location')
            ->where('type', ExceptionType::Closed->value)
            ->where('date_from', '<=', $last)
            ->where('date_until', '>=', $first)
            ->get()
            ->flatMap(function (ScheduleException $e) use ($first, $last, $tz) {
                $columns = $this->closureColumns($e);

                if ($columns === []) {
                    return [];
                }

                $from = max($e->date_from->format('Y-m-d'), $first);
                $until = min($e->date_until->format('Y-m-d'), $last);

                return collect(CarbonPeriod::create($from, $until))
                    ->map(fn ($day) => $this->closureEvent($e, $day->format('Y-m-d'), $columns, $tz));
            })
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
     * @param  list<int|string>  $columns
     */
    private function closureEvent(ScheduleException $e, string $day, array $columns, string $tz): CalendarEvent
    {
        $start = CarbonImmutable::parse($day.' '.($e->time_from ?? '00:00'), $tz);
        $end = $e->time_until !== null
            ? CarbonImmutable::parse($day.' '.$e->time_until, $tz)
            : CarbonImmutable::parse($day, $tz)->addDay();
        $label = 'Zatvoreno · '.$e->reason.($e->location && $this->showsLocation() ? ' · '.$e->location->name : '');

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
