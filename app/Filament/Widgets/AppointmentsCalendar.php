<?php

namespace App\Filament\Widgets;

use App\Actions\Appointments\ChangeAppointmentEnd;
use App\Enums\AppointmentStatus;
use App\Filament\Actions\AppointmentActions;
use App\Filament\Resources\Appointments\AppointmentResource;
use App\Filament\Widgets\Concerns\HasDayNotes;
use App\Filament\Widgets\Concerns\ShowsClosures;
use App\Models\Appointment;
use App\Models\DayNote;
use App\Models\Location;
use App\Models\Service;
use App\Models\Tag;
use App\Models\User;
use App\Services\Availability\AvailabilityService;
use App\Support\AppointmentFilters;
use App\Support\HexColor;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\ToggleButtons;
use Filament\Support\Icons\Heroicon;
use Guava\Calendar\Enums\CalendarViewType;
use Guava\Calendar\Filament\CalendarWidget;
use Guava\Calendar\ValueObjects\CalendarEvent;
use Guava\Calendar\ValueObjects\CalendarResource;
use Guava\Calendar\ValueObjects\DateClickInfo;
use Guava\Calendar\ValueObjects\EventClickInfo;
use Guava\Calendar\ValueObjects\EventDropInfo;
use Guava\Calendar\ValueObjects\EventResizeInfo;
use Guava\Calendar\ValueObjects\FetchInfo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Calendar by resources (column = staff member) for day/week, plus month
 * (docs/06-admin.md → Kalendar). Times are shown in Europe/Zagreb whatever
 * the browser's zone. Click on an event opens it; click on an empty spot
 * opens "Novi termin" prefilled; drag & drop asks for confirmation and
 * goes through MoveAppointment.
 */
class AppointmentsCalendar extends CalendarWidget
{
    use HasDayNotes;
    use ShowsClosures;

    protected CalendarViewType $calendarView = CalendarViewType::ResourceTimeGridDay;

    protected bool $useFilamentTimezone = true;

    protected bool $eventDragEnabled = true;

    /** Bottom edge of an event dragged = "Promijeni kraj" (user request 17.12.2026.). */
    protected bool $eventResizeEnabled = true;

    protected bool $dateClickEnabled = true;

    /** Click on an event opens it (/admin/termini/{id}, the event's url). */
    protected bool $eventClickEnabled = true;

    protected ?string $locale = 'hr';

    protected string|\Illuminate\Support\HtmlString|bool|null $heading = null;

    /** @var array<string, mixed> AppointmentFilters keys (without dates). */
    public array $filters = [];

    /** user | service | location */
    public string $colorBy = 'user';

    /**
     * Neutral background for working hours (day/week views). Transparency is
     * in the colour, the event itself is opaque (theme.css), so the location
     * stripe keeps its full colour.
     */
    public const WORKING_HOURS_COLOR = 'rgb(0 0 0 / 0.05)';

    /**
     * Per request (private, not Livewire state): the staff columns and all
     * locations are read once and shared by resources, events and working
     * hours (user request 06.12.2026.: no duplicate queries).
     *
     * @var EloquentCollection<int, User>|null
     */
    private ?EloquentCollection $staff = null;

    /** @var EloquentCollection<int, Location>|null keyed by id */
    private ?EloquentCollection $locations = null;

    /** @var list<int|string>|null resource ids of the columns, once per request */
    private ?array $columnIds = null;

    /**
     * @return array<string, mixed>
     */
    public function getOptions(): array
    {
        $time = ['hour' => '2-digit', 'minute' => '2-digit', 'hour12' => false];

        return [
            'headerToolbar' => [
                'start' => 'prev,next today',
                'center' => 'title',
                'end' => $this->viewButtons(),
            ],
            'buttonText' => [
                'today' => 'Danas',
                'dayGridMonth' => 'Mjesec',
                'timeGridDay' => 'Dan',
                'timeGridWeek' => 'Tjedan',
                'resourceTimeGridDay' => 'Dan',
                'resourceTimeGridWeek' => 'Tjedan',
            ],
            // Top row for the day's note (HasDayNotes), user request 14.12.2026.
            'allDaySlot' => true,
            'allDayContent' => 'Bilješke',
            // Profile switch "Subote i nedjelje u kalendaru" (user request 14.12.2026.).
            'hiddenDays' => auth()->user()?->calendar_weekends === false ? [0, 6] : [],
            'nowIndicator' => true,
            'slotMinTime' => '07:00',
            'slotMaxTime' => '21:00',
            'slotDuration' => '00:15',
            'slotLabelInterval' => '01:00',
            'scrollTime' => '07:30',
            'eventTimeFormat' => $time,
            'slotLabelFormat' => $time,
            // Numeric dates (dd.mm.yyyy); the month view shows "ožujak 2027".
            'titleFormat' => ['day' => '2-digit', 'month' => '2-digit', 'year' => 'numeric'],
            'dayHeaderFormat' => ['weekday' => 'short', 'day' => '2-digit', 'month' => '2-digit'],
            'views' => [
                'dayGridMonth' => [
                    'titleFormat' => ['month' => 'long', 'year' => 'numeric'],
                    'dayHeaderFormat' => ['weekday' => 'short'],
                ],
            ],
            'datesAboveResources' => true,
        ];
    }

    protected function viewButtons(): string
    {
        return 'resourceTimeGridDay,resourceTimeGridWeek,dayGridMonth';
    }

    /**
     * @return Collection<int, CalendarResource>
     */
    protected function getResources(): Collection
    {
        return $this->staff()
            ->map(fn (User $user) => CalendarResource::make($user->id)
                ->title($user->name)
                ->eventBackgroundColor(HexColor::orDefault($user->color)));
    }

    /**
     * @return list<int|string>
     */
    protected function columnIds(): array
    {
        return $this->columnIds ??= $this->getResources()->map(fn (CalendarResource $r) => $r->getId())->values()->all();
    }

    /**
     * @return EloquentCollection<int, User>
     */
    protected function staff(): EloquentCollection
    {
        return $this->staff ??= $this->staffQuery()->get();
    }

    /**
     * @return EloquentCollection<int, Location>
     */
    protected function locations(): EloquentCollection
    {
        return $this->locations ??= Location::query()->orderBy('sort')->get()->keyBy('id');
    }

    /**
     * @return Builder<User>
     */
    protected function staffQuery(): Builder
    {
        return User::query()
            ->where('is_active', true)
            ->whereHas('services')
            ->when(filled($this->filters['user_ids'] ?? null), fn (Builder $q) => $q->whereKey($this->filters['user_ids']))
            ->orderBy('name');
    }

    /**
     * @return Builder<Appointment>
     */
    public function eventsQuery(CarbonImmutable $from, CarbonImmutable $until): Builder
    {
        $query = Appointment::query()
            ->with(['patient', 'service', 'tags'])
            ->where('starts_at', '<', $until->utc()->format('Y-m-d H:i:s'))
            ->where('ends_at', '>', $from->utc()->format('Y-m-d H:i:s'))
            ->orderBy('starts_at');

        return AppointmentFilters::apply($query, $this->activeFilters());
    }

    /**
     * @return array<string, mixed>
     */
    protected function activeFilters(): array
    {
        return AppointmentFilters::clean($this->filters);
    }

    /**
     * @return Collection<int, CalendarEvent>
     */
    protected function getEvents(FetchInfo $info): Collection
    {
        $appointments = $this->eventsQuery($info->start, $info->end)->get()
            ->each(function (Appointment $a) {
                $a->setRelation('location', $this->locations()->get($a->location_id));

                if ($user = $this->staff()->find($a->user_id)) {
                    $a->setRelation('user', $user);
                }
            })
            // Staff no longer in the columns (inactive, filtered out): one query, only if any.
            ->loadMissing('user');

        return $appointments
            ->map(fn (Appointment $a) => $this->toEvent($a))
            ->concat($this->workingHourEvents($info))
            ->concat($this->closureEvents($info))
            ->concat($this->dayNoteEvents($info));
    }

    /**
     * Working hours as a grey background, with a top edge in the location's
     * colour (user request 04.12.2026.). Only day/week views: in the month
     * view a background would shade whole days.
     *
     * @return Collection<int, CalendarEvent>
     */
    protected function workingHourEvents(FetchInfo $info): Collection
    {
        $tz = config('booking.timezone');
        $first = $info->start->setTimezone($tz)->toDateString();
        $last = $info->end->setTimezone($tz)->subSecond()->toDateString();

        if (CarbonImmutable::parse($first)->diffInDays(CarbonImmutable::parse($last)) > 7) {
            return collect();
        }

        return collect(app(AvailabilityService::class)->workingHours($this->staff(), $first, $last, $this->locations()))
            ->map(fn (array $h) => $this->workingHourEvent($h));
    }

    /**
     * @param  array{user_id: int, location: Location, start: CarbonImmutable, end: CarbonImmutable}  $h
     */
    protected function workingHourEvent(array $h): CalendarEvent
    {
        return CalendarEvent::make()
            ->title('Radno vrijeme · '.$h['location']->name)
            ->start($h['start'])
            ->end($h['end'])
            ->resourceId($h['user_id'])
            ->displayBackground()
            ->backgroundColor(self::WORKING_HOURS_COLOR)
            ->styles(['box-shadow: inset 0 3px 0 '.HexColor::orDefault($h['location']->color) => $this->showsLocation()])
            ->classNames(['fts-working-hours']);
    }

    /** Location in the title and as a stripe: only when there are several and the columns don't show it. */
    protected function showsLocation(): bool
    {
        return $this->locations()->count() > 1;
    }

    /** Calendar column of an appointment. */
    protected function resourceIdFor(Appointment $a): int
    {
        return $a->user_id;
    }

    protected function eventTitle(Appointment $a): string
    {
        $patient = $a->patient;
        $name = $patient?->isAnonymized() || ! $patient
            ? 'Pacijent'
            : trim($patient->last_name.' '.mb_substr((string) $patient->first_name, 0, 1).'.');

        return $name.' · '.$a->service?->name
            .($this->showsLocation() && $a->location ? ' · '.$a->location->name : '')
            .($a->status === AppointmentStatus::PendingVerification ? ' (čeka potvrdu)' : '');
    }

    protected function toEvent(Appointment $a): CalendarEvent
    {
        $movable = in_array($a->status, [AppointmentStatus::Booked, AppointmentStatus::PatientConfirmed], true);
        $faded = in_array($a->status, [AppointmentStatus::Cancelled, AppointmentStatus::Expired, AppointmentStatus::NoShow], true);
        $color = HexColor::orDefault(match ($this->colorBy) {
            'service' => $a->service?->color,
            'location' => $a->location?->color,
            default => $a->user?->color,
        });
        $showLocation = $this->showsLocation();

        return CalendarEvent::make($a)
            ->title($this->eventTitle($a))
            ->start($a->starts_at)
            ->end($a->ends_at)
            ->resourceId($this->resourceIdFor($a))
            ->backgroundColor($color)
            ->textColor('#ffffff')
            ->startEditable($movable)
            ->durationEditable(in_array($a->status, ChangeAppointmentEnd::CHANGEABLE, true))
            ->styles([
                'opacity: 0.5' => $faded,
                'text-decoration: line-through' => $a->status === AppointmentStatus::Cancelled,
                'outline: 2px dashed #f59e0b' => $a->outside_policy,
                // Location stripe, unless the colour already shows the location.
                // A border (not a shadow) so the text starts after the stripe.
                'border-inline-start: 5px solid '.HexColor::orDefault($a->location?->color) => $showLocation && $this->colorBy !== 'location',
            ])
            ->classNames(['fts-status', 'fts-status-'.$a->status->value]) // corner mark, CSS in admin theme
            ->extendedProp('status', $a->status->value)
            ->extendedProp('time', $a->starts_at->setTimezone(config('booking.timezone'))->format('H:i').'–'.$a->ends_at->setTimezone(config('booking.timezone'))->format('H:i'))
            ->extendedProp('tooltip', view('filament.calendar.event-tooltip', ['appointment' => $a])->render())
            ->url(AppointmentResource::getUrl('view', ['record' => $a]), '_self');
    }

    /**
     * Event body as the calendar draws it (time + title), with a hover card
     * of the appointment (user request 11.12.2026.): the card is server-side
     * escaped HTML in extendedProps.tooltip, shown by Filament's x-tooltip.
     * Rendered once and reused for every event (guava/calendar).
     */
    protected function eventContent(): string
    {
        return <<<'HTML'
            <template x-if="event.extendedProps.note">
                <div class="fts-day-note-content" x-tooltip="{ content: event.extendedProps.note, allowHTML: true, theme: $store.theme, placement: 'bottom', maxWidth: 340 }" x-text="event.title"></div>
            </template>
            <template x-if="event.extendedProps.closed">
                <div class="fts-closed-label" x-text="event.extendedProps.closed"></div>
            </template>
            <template x-if="event.extendedProps.tooltip">
                <div class="fts-event-content" x-tooltip="{ content: event.extendedProps.tooltip, allowHTML: true, theme: $store.theme, placement: 'right', maxWidth: 340, delay: [200, 0] }">
                    <time class="ec-event-time" x-text="event.extendedProps.time"></time>
                    <h4 class="ec-event-title" x-text="event.title"></h4>
                </div>
            </template>
            HTML;
    }

    /**
     * Empty spot → "Novi termin" with the time and the column's user; the
     * "Bilješke" row of the day/week view → the day's note.
     */
    protected function onDateClick(DateClickInfo $info): void
    {
        if ($info->allDay && $info->view->type !== CalendarViewType::DayGridMonth) {
            $this->mountDayNote($info->date->setTimezone(config('booking.timezone')));

            return;
        }

        $this->redirect(AppointmentResource::getUrl('create', array_filter([
            'start' => $info->date->toIso8601String(),
            ...$this->columnPrefill($info->resource?->getId()),
        ])));
    }

    /**
     * Appointments open by their URL; a day note opens its modal.
     */
    protected function onEventClick(EventClickInfo $info, Model $event, ?string $action = null): void
    {
        if ($event instanceof DayNote) {
            $this->mountDayNote(CarbonImmutable::parse($event->date->format('Y-m-d')));
        }
    }

    /**
     * "Novi termin" query parameters for a clicked column.
     *
     * @return array<string, mixed>
     */
    protected function columnPrefill(int|string|null $resourceId): array
    {
        return ['user' => $resourceId ?? $this->defaultUserId()];
    }

    protected function defaultUserId(): ?int
    {
        return null;
    }

    /**
     * The drop is reverted at once; the move modal (prefilled with the new
     * time and column) does the real move and refreshes the calendar.
     */
    protected function onEventDrop(EventDropInfo $info, Model $event): bool
    {
        $newResource = $this->getRawCalendarContextData('newResource.id');

        $this->mountAction('moveAppointment', [
            'appointment' => $event->getKey(),
            'start' => $info->event->getStart()->toIso8601String(),
            ...$this->droppedColumn($newResource !== null ? (int) $newResource : null, $event),
        ]);

        return false;
    }

    /**
     * Like the drop: reverted at once, the "Promijeni kraj" modal (prefilled
     * with the new end) does the real change and refreshes the calendar.
     */
    protected function onEventResize(EventResizeInfo $info, Model $event): bool
    {
        $this->mountAction('changeAppointmentEnd', [
            'appointment' => $event->getKey(),
            'end' => $info->event->getEnd()->toIso8601String(),
        ]);

        return false;
    }

    public function changeAppointmentEndAction(): Action
    {
        return AppointmentActions::changeEnd()
            ->name('changeAppointmentEnd')
            ->record(fn (array $arguments) => Appointment::query()->with(['service'])->find($arguments['appointment'] ?? null))
            ->after(fn () => $this->refreshRecords());
    }

    /**
     * Move-modal arguments for the column an event was dropped into (null = same column).
     *
     * @return array<string, int|null>
     */
    protected function droppedColumn(?int $resourceId, Model $event): array
    {
        return ['user_id' => $resourceId];
    }

    public function moveAppointmentAction(): Action
    {
        return AppointmentActions::move()
            ->name('moveAppointment')
            ->record(fn (array $arguments) => Appointment::query()->with(['patient', 'service'])->find($arguments['appointment'] ?? null))
            ->after(fn () => $this->refreshRecords());
    }

    public function getHeaderActions(): array
    {
        return [
            Action::make('filters')
                ->label('Filteri')
                ->icon(Heroicon::OutlinedFunnel)
                ->color('gray')
                ->badge(fn () => count(AppointmentFilters::clean($this->filters)) ?: null)
                ->fillForm(fn () => [...$this->filters, 'color_by' => $this->colorBy])
                ->schema($this->filterSchema())
                ->action(function (array $data) {
                    $this->colorBy = $data['color_by'] ?? 'user';
                    unset($data['color_by']);
                    $this->filters = AppointmentFilters::clean($data);
                    $this->staff = null;
                    $this->columnIds = null;
                    $this->refreshResources();
                    $this->refreshRecords();
                }),
        ];
    }

    /**
     * @return list<Field>
     */
    protected function filterSchema(): array
    {

        return [
            Select::make('location_ids')->label('Lokacija')->multiple()
                ->options(fn () => Location::query()->orderBy('sort')->pluck('name', 'id'))
                ->tip('Prikaži samo termine na odabranim lokacijama. Primjer: samo "Centar".'),
            Select::make('user_ids')->label('Djelatnik')->multiple()
                ->options(fn () => User::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id'))
                ->tip('Stupci kalendara samo za odabrane djelatnike. Primjer: Ana i Ivo.'),
            Select::make('service_ids')->label('Usluga')->multiple()
                ->options(fn () => Service::query()->orderBy('sort')->pluck('name', 'id'))
                ->tip('Samo termini odabranih usluga. Primjer: samo "Prvi pregled".'),
            Select::make('statuses')->label('Status')->multiple()
                ->options(AppointmentStatus::class)
                ->placeholder('Svi osim otkazanih i isteklih')
                ->tip('Prazno = svi osim otkazanih i isteklih. Primjer: odaberi "Otkazan" da vidiš otkazane.'),
            Select::make('tag_ids')->label('Tag')->multiple()
                ->options(fn () => Tag::getWithType(Tag::TYPE_APPOINTMENT)->mapWithKeys(fn (Tag $t) => [$t->id => $t->name]))
                ->tip('Samo termini s barem jednim od odabranih tagova. Primjer: "Hitno".'),
            ToggleButtons::make('color_by')->label('Boja termina')->inline()
                ->options(['user' => 'Djelatnik', 'service' => 'Usluga', 'location' => 'Lokacija'])
                ->default($this->colorBy)
                ->tip('Bojaj termine po boji djelatnika, usluge ili lokacije (boje se postavljaju u Postavkama). Primjer: "Lokacija" kad radiš na dvije lokacije.'),
        ];
    }
}
