<?php

namespace App\Filament\Widgets;

use App\Models\Appointment;
use App\Models\Location;
use App\Models\ScheduleException;
use App\Support\HexColor;
use Carbon\CarbonImmutable;
use Filament\Forms\Components\Field;
use Guava\Calendar\Enums\CalendarViewType;
use Guava\Calendar\ValueObjects\CalendarEvent;
use Guava\Calendar\ValueObjects\CalendarResource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * "Kalendar – lokacije": one column per location, appointments in the
 * staff member's colour (user request 11.12.2026., docs/06-admin.md).
 * Same events, filters, click and drag & drop as "Kalendar – osoblje";
 * a drop into another column moves the appointment to that location.
 */
class LocationsCalendar extends AppointmentsCalendar
{
    /** Opens on the whole week, each day split by location (user request 14.12.2026.). */
    protected CalendarViewType $calendarView = CalendarViewType::ResourceTimeGridWeek;

    /**
     * Active locations; the location filter picks the columns.
     *
     * @return Collection<int, CalendarResource>
     */
    protected function getResources(): Collection
    {
        $only = $this->filters['location_ids'] ?? [];

        return $this->locations()
            ->filter(fn (Location $location) => $location->is_active && ($only === [] || in_array($location->id, array_map('intval', $only), true)))
            ->values()
            ->map(fn (Location $location) => CalendarResource::make($location->id)->title($location->name));
    }

    protected function resourceIdFor(Appointment $a): int
    {
        return $a->location_id;
    }

    /** The column already says where; the colour (and the title) say who. */
    protected function showsLocation(): bool
    {
        return false;
    }

    protected function eventTitle(Appointment $a): string
    {
        return parent::eventTitle($a).($a->user ? ' · '.$a->user->name : '');
    }

    /**
     * Grey background where someone works, with a top edge in that
     * person's colour (several people at one location stack).
     *
     * @param  array{user_id: int, location: Location, start: CarbonImmutable, end: CarbonImmutable}  $h
     */
    protected function workingHourEvent(array $h): CalendarEvent
    {
        $user = $this->staff()->find($h['user_id']);

        return CalendarEvent::make()
            ->title('Radno vrijeme · '.($user->name ?? ''))
            ->start($h['start'])
            ->end($h['end'])
            ->resourceId($h['location']->id)
            ->displayBackground()
            ->backgroundColor(self::WORKING_HOURS_COLOR)
            ->styles(['box-shadow: inset 0 3px 0 '.HexColor::orDefault($user?->color) => true])
            ->classNames(['fts-working-hours']);
    }

    /**
     * @return array<string, mixed>
     */
    protected function columnPrefill(int|string|null $resourceId): array
    {
        return ['location' => $resourceId];
    }

    /**
     * The column is the location, also when the drop stays in it (otherwise
     * the move modal would pick where the person works at the new time).
     *
     * @return array<string, int|null>
     */
    protected function droppedColumn(?int $resourceId, Model $event): array
    {
        return ['location_id' => $resourceId ?? $event->getAttribute('location_id')];
    }

    /**
     * Holidays and closed locations; a person's leave is not shown here
     * (the location stays open), it is in "Kalendar – osoblje".
     *
     * @return list<int|string>
     */
    protected function closureColumns(ScheduleException $e): array
    {
        if ($e->user_id !== null) {
            return [];
        }

        $ids = $this->columnIds();

        return $e->location_id === null ? $ids : array_values(array_intersect($ids, [$e->location_id]));
    }

    /**
     * Columns are locations here: their filter says so.
     *
     * @return list<Field>
     */
    protected function filterSchema(): array
    {
        return array_map(fn (Field $field) => match ($field->getName()) {
            'location_ids' => $field->tip('Stupci kalendara samo za odabrane lokacije. Primjer: Centar i Siget.'),
            'user_ids' => $field->tip('Samo termini odabranih djelatnika. Primjer: Ana i Ivo.'),
            default => $field,
        }, parent::filterSchema());
    }
}
