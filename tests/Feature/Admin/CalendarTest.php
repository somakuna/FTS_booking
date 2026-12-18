<?php

use App\Enums\AppointmentStatus;
use App\Enums\ExceptionType;
use App\Filament\Pages\Agenda;
use App\Filament\Pages\Auth\EditProfile;
use App\Filament\Pages\Calendar;
use App\Filament\Pages\LocationsCalendarPage;
use App\Filament\Pages\MyCalendarPage;
use App\Filament\Resources\Appointments\Pages\ListAppointments;
use App\Filament\Resources\WorkSchedules\Pages\ListWorkSchedules;
use App\Filament\Support\LocationBadge;
use App\Filament\Widgets\AppointmentsCalendar;
use App\Filament\Widgets\LocationsCalendar;
use App\Filament\Widgets\MyCalendar;
use App\Models\Appointment;
use App\Models\DayNote;
use App\Models\Location;
use App\Models\Patient;
use App\Models\ScheduleException;
use App\Models\Service;
use App\Models\Tag;
use App\Models\User;
use App\Models\WorkSchedule;
use Carbon\CarbonImmutable;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\Width;
use Guava\Calendar\Enums\CalendarViewType;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-02-22 08:00', 'Europe/Zagreb'));
    $this->admin = User::factory()->create(['name' => 'Admin']);
    $this->actingAs($this->admin);

    $this->service = Service::factory()->create(['duration_minutes' => 30]);
    $this->location = Location::factory()->create();
    $this->ana = User::factory()->create(['name' => 'Ana', 'color' => '#dc2626']);
    $this->ivo = User::factory()->create(['name' => 'Ivo']);
    $this->service->locations()->attach($this->location);
    $this->service->users()->attach([$this->ana->id, $this->ivo->id]);

    foreach ([$this->ana, $this->ivo] as $user) {
        WorkSchedule::factory()->create(['user_id' => $user->id, 'location_id' => $this->location->id, 'starts_at' => '08:00', 'ends_at' => '12:00']);
    }

    $this->appointment = Appointment::factory()->at('2027-03-01 09:00', $this->service)->create([
        'patient_id' => Patient::factory()->create(['first_name' => 'Marko', 'last_name' => 'Horvat'])->id,
        'user_id' => $this->ana->id,
        'location_id' => $this->location->id,
    ]);
});

/** What the browser sends for a day (the calendar shows Europe/Zagreb). */
function fetchDay(string $date): array
{
    return ['startStr' => "{$date}T00:00:00", 'endStr' => CarbonImmutable::parse($date)->addDay()->format('Y-m-d').'T00:00:00', 'tzOffset' => 60];
}

/** Appointments only, without the grey working-hours background. */
function appointmentEvents(array $events): array
{
    return array_values(array_filter($events, fn (array $e) => ($e['display'] ?? null) !== 'background'));
}

it('opens all calendar pages', function () {
    $this->get('/admin/kalendar')->assertOk()->assertSee('Kalendar – osoblje');
    $this->get('/admin/kalendar-lokacije')->assertOk()->assertSee('Kalendar – lokacije')
        ->assertSeeInOrder(['fts-status-legend-mark', 'Ana', 'Ivo', 'Widgets\LocationsCalendar'], false);
    $this->get('/admin/moj-kalendar')->assertOk();
});

it('shows appointments in Zagreb time in the column of the user', function () {
    $events = appointmentEvents(Livewire::test(AppointmentsCalendar::class)->instance()->getEventsJs(fetchDay('2027-03-01')));

    expect($events)->toHaveCount(1)
        ->and($events[0]['title'])->toBe('Horvat M. · '.$this->service->name)
        ->and($events[0]['start'])->toBe('2027-03-01T09:00:00+01:00')
        ->and($events[0]['resourceIds'])->toBe([$this->ana->id])
        ->and($events[0]['backgroundColor'])->toBe('#dc2626')
        ->and($events[0]['extendedProps']['url'])->toEndWith("/admin/termini/{$this->appointment->id}");

    expect(appointmentEvents(Livewire::test(AppointmentsCalendar::class)->instance()->getEventsJs(fetchDay('2027-03-02'))))->toBe([]);
});

it('marks the status in the corner (CSS class) and shows a legend', function () {
    $event = appointmentEvents(Livewire::test(AppointmentsCalendar::class)->instance()->getEventsJs(fetchDay('2027-03-01')))[0];

    expect($event['classNames'])->toBe('fts-status fts-status-booked');

    // Legend above the calendar (user request 03.12.2026.)
    $this->get('/admin/kalendar')
        ->assertSee('fts-status-legend-mark fts-status-no_show', false)->assertSee('Nije došao')
        ->assertSeeInOrder(['fts-status-legend-mark', 'Widgets\AppointmentsCalendar'], false);
    $this->get('/admin/moj-kalendar')->assertSeeInOrder(['fts-status-legend-mark', 'Widgets\MyCalendar'], false);
});

it('opens an appointment on click (event click enabled, url in the same tab)', function () {
    $calendar = Livewire::test(AppointmentsCalendar::class)->instance();
    $event = appointmentEvents($calendar->getEventsJs(fetchDay('2027-03-01')))[0];

    expect($calendar->isEventClickEnabled())->toBeTrue()
        ->and(Livewire::test(MyCalendar::class)->instance()->isEventClickEnabled())->toBeTrue()
        ->and($event['extendedProps']['url_target'] ?? null)->toBe('_self');
});

it('hides cancelled appointments unless filtered for and locks them against dragging', function () {
    $this->appointment->transitionTo(AppointmentStatus::Cancelled);

    $calendar = Livewire::test(AppointmentsCalendar::class);
    expect(appointmentEvents($calendar->instance()->getEventsJs(fetchDay('2027-03-01'))))->toBe([]);

    $calendar->callAction('filters', data: ['statuses' => [AppointmentStatus::Cancelled->value], 'color_by' => 'service']);
    $events = appointmentEvents($calendar->instance()->getEventsJs(fetchDay('2027-03-01')));

    expect($events)->toHaveCount(1)
        ->and($events[0]['startEditable'])->toBeFalse()
        ->and($events[0]['backgroundColor'])->toBe($this->service->color);
});

it('lists one column per active staff member with services', function () {
    User::factory()->create(['name' => 'Bez usluga']);
    User::factory()->create(['name' => 'Neaktivan', 'is_active' => false])->services()->attach($this->service);

    $resources = collect(Livewire::test(AppointmentsCalendar::class)->instance()->getResourcesJs())->pluck('title')->all();

    expect($resources)->toBe(['Ana', 'Ivo']);
});

it('opens a new appointment when an empty spot is clicked', function () {
    Livewire::test(AppointmentsCalendar::class)
        ->call('onDateClickJs', [
            'date' => '2027-03-01T09:30:00.000Z', // the 10:30 slot, clicked in a UTC+1 browser
            'allDay' => false,
            'view' => ['type' => 'resourceTimeGridDay', 'title' => '', 'currentStart' => '2027-03-01T00:00:00.000Z', 'currentEnd' => '2027-03-02T00:00:00.000Z', 'activeStart' => '2027-03-01T00:00:00.000Z', 'activeEnd' => '2027-03-02T00:00:00.000Z'],
            'resource' => ['id' => $this->ivo->id, 'title' => 'Ivo'],
            'tzOffset' => 60,
        ])
        ->assertRedirectContains('/admin/termini/novi')
        ->assertRedirectContains('user='.$this->ivo->id)
        ->assertRedirectContains('start=2027-03-01T10%3A30%3A00%2B01%3A00');
});

it('moves an appointment by drag and drop after confirmation', function () {
    $calendar = Livewire::test(AppointmentsCalendar::class);
    $event = appointmentEvents($calendar->instance()->getEventsJs(fetchDay('2027-03-01')))[0];

    // dropped on the 10:00 slot of Ivo's column, in a UTC+1 browser
    $dropped = [...$event, 'start' => '2027-03-01T09:00:00.000Z', 'end' => '2027-03-01T09:30:00.000Z'];

    $calendar->call('onEventDropJs', [
        'event' => $dropped,
        'oldEvent' => $event,
        'oldResource' => ['id' => $this->ana->id],
        'newResource' => ['id' => $this->ivo->id],
        'view' => ['type' => 'resourceTimeGridDay', 'title' => '', 'currentStart' => '2027-03-01T00:00:00.000Z', 'currentEnd' => '2027-03-02T00:00:00.000Z', 'activeStart' => '2027-03-01T00:00:00.000Z', 'activeEnd' => '2027-03-02T00:00:00.000Z'],
        'tzOffset' => 60,
    ])
        ->assertReturned(false) // reverted until confirmed
        ->assertActionMounted('moveAppointment')
        ->assertSchemaStateSet(['date' => '2027-03-01', 'time' => '10:00', 'user_id' => $this->ivo->id], 'mountedActionSchema0');

    expect($this->appointment->fresh()->user_id)->toBe($this->ana->id);

    $calendar->callMountedAction()->assertHasNoErrors();

    $a = $this->appointment->fresh();
    expect($a->user_id)->toBe($this->ivo->id)
        ->and($a->starts_at->setTimezone('Europe/Zagreb')->format('H:i'))->toBe('10:00');
});

it('changes the end by dragging the bottom edge, after confirmation (user request 17.12.2026.)', function () {
    $calendar = Livewire::test(AppointmentsCalendar::class);
    $event = appointmentEvents($calendar->instance()->getEventsJs(fetchDay('2027-03-01')))[0];

    expect($calendar->instance()->isEventResizeEnabled())->toBeTrue()
        ->and($event['durationEditable'] ?? true)->toBeTrue();

    // 09:00–09:30 stretched to 09:50, in a UTC+1 browser
    $calendar->call('onEventResizeJs', [
        'event' => [...$event, 'end' => '2027-03-01T08:50:00.000Z'],
        'oldEvent' => $event,
        'endDelta' => ['seconds' => 1200],
        'view' => ['type' => 'resourceTimeGridDay', 'title' => '', 'currentStart' => '2027-03-01T00:00:00.000Z', 'currentEnd' => '2027-03-02T00:00:00.000Z', 'activeStart' => '2027-03-01T00:00:00.000Z', 'activeEnd' => '2027-03-02T00:00:00.000Z'],
        'tzOffset' => 60,
    ])
        ->assertReturned(false) // reverted until confirmed
        ->assertActionMounted('changeAppointmentEnd')
        ->assertSchemaStateSet(['end' => '09:50'], 'mountedActionSchema0');

    expect($this->appointment->fresh()->durationMinutes())->toBe(30);

    $calendar->callMountedAction()->assertHasNoErrors();

    expect($this->appointment->fresh()->ends_at->setTimezone('Europe/Zagreb')->format('H:i'))->toBe('09:50');

    // Not for appointments that no longer hold time (completed).
    $this->appointment->fresh()->transitionTo(AppointmentStatus::Completed);
    $event = appointmentEvents(Livewire::test(AppointmentsCalendar::class)->instance()->getEventsJs(fetchDay('2027-03-01')))[0];

    expect($event['durationEditable'] ?? null)->toBeFalse();
});

it('shows only my appointments in Moj kalendar', function () {
    Appointment::factory()->at('2027-03-01 10:00', $this->service)->create(['user_id' => $this->admin->id, 'location_id' => $this->location->id]);

    $calendar = Livewire::test(MyCalendar::class);
    $events = appointmentEvents($calendar->instance()->getEventsJs(fetchDay('2027-03-01')));

    expect($events)->toHaveCount(1)
        ->and($events[0]['start'])->toBe('2027-03-01T10:00:00+01:00');

    // a staff filter cannot widen it
    $calendar->set('filters', ['user_ids' => [$this->ana->id]]);
    expect(appointmentEvents($calendar->instance()->getEventsJs(fetchDay('2027-03-01'))))->toHaveCount(1);
});

describe('locations and working hours (user request 04.12.2026.)', function () {
    beforeEach(function () {
        $this->west = Location::factory()->create(['name' => 'Zapad', 'color' => '#7c3aed']);
        $this->service->locations()->attach($this->west);
        // Ana: Centar in the morning (beforeEach), Zapad in the afternoon
        WorkSchedule::factory()->create(['user_id' => $this->ana->id, 'location_id' => $this->west->id, 'starts_at' => '14:00', 'ends_at' => '18:00']);
        Appointment::factory()->at('2027-03-01 15:00', $this->service)->create(['user_id' => $this->ana->id, 'location_id' => $this->west->id]);
    });

    it('names the location and marks it with a stripe in its colour', function () {
        $events = appointmentEvents(Livewire::test(AppointmentsCalendar::class)->instance()->getEventsJs(fetchDay('2027-03-01')));
        $afternoon = collect($events)->firstWhere('start', '2027-03-01T15:00:00+01:00');

        expect($afternoon['title'])->toEndWith(' · Zapad')
            ->and($afternoon['backgroundColor'])->toBe('#dc2626') // still Ana's colour
            ->and($afternoon['styles'])->toContain('border-inline-start: 5px solid #7c3aed');
    });

    it('colours by location in Moj kalendar, without the stripe', function () {
        $this->actingAs($this->ana);
        $events = appointmentEvents(Livewire::test(MyCalendar::class)->instance()->getEventsJs(fetchDay('2027-03-01')));
        $afternoon = collect($events)->firstWhere('start', '2027-03-01T15:00:00+01:00');

        expect($afternoon['backgroundColor'])->toBe('#7c3aed')
            ->and($afternoon['styles'])->not->toContain('border-inline-start');
    });

    it('shows working hours per location as a grey background, appointments not cut out', function () {
        $this->actingAs($this->ana);
        $background = collect(Livewire::test(MyCalendar::class)->instance()->getEventsJs(fetchDay('2027-03-01')))
            ->where('display', 'background')->values();

        expect($background->map(fn ($e) => [substr($e['start'], 11, 5), substr($e['end'], 11, 5), $e['title']])->all())->toBe([
            ['08:00', '12:00', 'Radno vrijeme · '.$this->location->name],
            ['14:00', '18:00', 'Radno vrijeme · Zapad'],
        ])
            ->and($background[0]['backgroundColor'])->toBe(AppointmentsCalendar::WORKING_HOURS_COLOR)
            ->and($background[1]['styles'])->toContain('#7c3aed');
    });

    it('leaves holidays and the month view without working hours', function () {
        $this->actingAs($this->ana);
        ScheduleException::factory()->holiday()->create(['date_from' => '2027-03-01', 'date_until' => '2027-03-01']);
        $calendar = Livewire::test(MyCalendar::class)->instance();
        $month = ['startStr' => '2027-02-22T00:00:00', 'endStr' => '2027-04-05T00:00:00', 'tzOffset' => 60];

        $workingHours = fn (array $events) => collect($events)->filter(fn (array $e) => str_contains($e['classNames'], 'fts-working-hours'));

        expect($workingHours($calendar->getEventsJs(fetchDay('2027-03-01'))))->toBeEmpty()
            ->and($workingHours($calendar->getEventsJs($month)))->toBeEmpty();
    });

    it('lists the location colours and the working hours in the legend', function () {
        $this->get('/admin/moj-kalendar')->assertSee('Radno vrijeme')->assertSee('Zapad')->assertSee('#7c3aed', false);
    });
});

it('shows the location as a badge in its colour in the lists (user request 04.12.2026.)', function () {
    $this->location->update(['color' => '#7c3aed']);
    $palette = LocationBadge::color($this->location->fresh());

    expect($palette)->toBe(Color::hex('#7c3aed'))
        ->and(LocationBadge::color(new Location(['color' => 'red; x'])))->toBe('gray')
        ->and(LocationBadge::color(null))->toBe('gray');

    $column = fn (string $component, string $name = 'location.name') => Livewire::test($component)->instance()
        ->getTable()->getColumn($name)->record($this->appointment->fresh(['location']));

    expect($column(ListAppointments::class)->getColor('x'))->toBe($palette)
        ->and($column(Agenda::class)->getColor('x'))->toBe($palette);

    $schedule = Livewire::test(ListWorkSchedules::class)->instance()
        ->getTable()->getColumn('location.name')->record(WorkSchedule::query()->with('location')->first());
    expect($schedule->getColor('x'))->toBe($palette);
});

it('takes the location where the new staff member works when dropped on them (user request 05.12.2026.)', function () {
    $siget = Location::factory()->create(['name' => 'Siget']);
    $this->service->locations()->attach($siget);
    // Ivo works in Siget on Monday afternoons; Ana's appointment is in the first location.
    WorkSchedule::factory()->create(['user_id' => $this->ivo->id, 'location_id' => $siget->id, 'starts_at' => '13:00', 'ends_at' => '17:00']);

    $calendar = Livewire::test(AppointmentsCalendar::class);
    $event = appointmentEvents($calendar->instance()->getEventsJs(fetchDay('2027-03-01')))[0];
    $view = ['type' => 'resourceTimeGridDay', 'title' => '', 'currentStart' => '2027-03-01T00:00:00.000Z', 'currentEnd' => '2027-03-02T00:00:00.000Z', 'activeStart' => '2027-03-01T00:00:00.000Z', 'activeEnd' => '2027-03-02T00:00:00.000Z'];

    // 14:00 in Ivo's column (13:00Z in a UTC+1 browser) → Siget.
    $calendar->call('onEventDropJs', [
        'event' => [...$event, 'start' => '2027-03-01T13:00:00.000Z', 'end' => '2027-03-01T13:30:00.000Z'],
        'oldEvent' => $event,
        'oldResource' => ['id' => $this->ana->id],
        'newResource' => ['id' => $this->ivo->id],
        'view' => $view,
        'tzOffset' => 60,
    ])->assertSchemaStateSet(['user_id' => $this->ivo->id, 'location_id' => $siget->id], 'mountedActionSchema0');

    // Changing the time in the modal to the morning brings the first location back.
    $calendar->fillForm(['time' => '10:00'], 'mountedActionSchema0')
        ->assertSchemaStateSet(['location_id' => $this->location->id], 'mountedActionSchema0');

    $calendar->fillForm(['time' => '14:00'], 'mountedActionSchema0')
        ->callMountedAction()
        ->assertHasNoErrors();

    $a = $this->appointment->fresh();
    expect($a->user_id)->toBe($this->ivo->id)
        ->and($a->location_id)->toBe($siget->id)
        ->and($a->outside_policy)->toBeFalse();
});

it('fetches the events without duplicate queries (user request 06.12.2026.)', function (string $widget) {
    $siget = Location::factory()->create(['name' => 'Siget']);
    WorkSchedule::factory()->create(['user_id' => $this->admin->id, 'location_id' => $siget->id, 'starts_at' => '13:00', 'ends_at' => '17:00']);
    $this->service->users()->attach($this->admin->id);
    Appointment::factory()->at('2027-03-01 14:00', $this->service)->create(['user_id' => $this->admin->id, 'location_id' => $siget->id]);

    $calendar = Livewire::test($widget);

    DB::flushQueryLog();
    DB::enableQueryLog();
    $calendar->call('getEventsJs', fetchDay('2027-03-01')); // a fresh request, like the browser's fetch
    $queries = DB::getQueryLog();
    DB::disableQueryLog();

    $keys = array_map(fn (array $q) => $q['query'].json_encode($q['bindings']), $queries);
    $sql = array_column($queries, 'query');
    // SQLite quotes "table", MariaDB `table`.
    $from = fn (string $table) => count(array_filter($sql, fn (string $q) => preg_match('/from ["`]'.$table.'["`]/', $q) === 1));

    expect(array_values(array_diff_assoc($keys, array_unique($keys))))->toBe([])
        ->and($from('locations'))->toBe(1)
        ->and($from('users'))->toBeLessThanOrEqual(1);
})->with([AppointmentsCalendar::class, MyCalendar::class, LocationsCalendar::class]);

describe('Kalendar – lokacije (user request 11.12.2026.)', function () {
    beforeEach(function () {
        $this->siget = Location::factory()->create(['name' => 'Siget', 'sort' => 5]);
        $this->service->locations()->attach($this->siget);
        WorkSchedule::factory()->create(['user_id' => $this->ivo->id, 'location_id' => $this->siget->id, 'starts_at' => '13:00', 'ends_at' => '17:00']);
    });

    it('has a column per active location and the appointment in the staff colour', function () {
        Location::factory()->create(['name' => 'Zatvorena', 'is_active' => false]);
        $calendar = Livewire::test(LocationsCalendar::class)->instance();

        $resources = collect($calendar->getResourcesJs())->pluck('title')->all();
        $events = appointmentEvents($calendar->getEventsJs(fetchDay('2027-03-01')));

        expect($resources)->toBe([$this->location->name, 'Siget'])
            ->and($events)->toHaveCount(1)
            ->and($events[0]['resourceIds'])->toBe([$this->location->id])
            ->and($events[0]['backgroundColor'])->toBe('#dc2626')
            ->and($events[0]['title'])->toBe('Horvat M. · '.$this->service->name.' · Ana');
    });

    it('opens on the whole week (user request 14.12.2026.)', function () {
        expect(Livewire::test(LocationsCalendar::class)->instance()->getCalendarView())->toBe(CalendarViewType::ResourceTimeGridWeek)
            ->and(Livewire::test(AppointmentsCalendar::class)->instance()->getCalendarView())->toBe(CalendarViewType::ResourceTimeGridDay);
    });

    it('shades working hours in the location column with the staff colour', function () {
        $background = collect(Livewire::test(LocationsCalendar::class)->instance()->getEventsJs(fetchDay('2027-03-01')))
            ->where('display', 'background')
            ->filter(fn (array $e) => $e['resourceIds'] === [$this->siget->id])
            ->values();

        expect($background)->toHaveCount(1)
            ->and($background[0]['title'])->toBe('Radno vrijeme · Ivo');
    });

    it('limits the columns with the location filter', function () {
        $calendar = Livewire::test(LocationsCalendar::class)
            ->callAction('filters', data: ['location_ids' => [$this->siget->id], 'color_by' => 'user']);

        expect(collect($calendar->instance()->getResourcesJs())->pluck('title')->all())->toBe(['Siget']);
    });

    it('opens a new appointment at the clicked location', function () {
        Livewire::test(LocationsCalendar::class)
            ->call('onDateClickJs', [
                'date' => '2027-03-01T13:00:00.000Z',
                'allDay' => false,
                'view' => ['type' => 'resourceTimeGridDay', 'title' => '', 'currentStart' => '2027-03-01T00:00:00.000Z', 'currentEnd' => '2027-03-02T00:00:00.000Z', 'activeStart' => '2027-03-01T00:00:00.000Z', 'activeEnd' => '2027-03-02T00:00:00.000Z'],
                'resource' => ['id' => $this->siget->id, 'title' => 'Siget'],
                'tzOffset' => 60,
            ])
            ->assertRedirectContains('location='.$this->siget->id)
            ->assertRedirectContains('start=2027-03-01T14%3A00%3A00%2B01%3A00');

        $this->get('/admin/termini/novi?location='.$this->siget->id)->assertOk();
    });

    it('moves to the location of the column it is dropped into, also within the column', function () {
        $calendar = Livewire::test(LocationsCalendar::class);
        $event = appointmentEvents($calendar->instance()->getEventsJs(fetchDay('2027-03-01')))[0];
        $view = ['type' => 'resourceTimeGridDay', 'title' => '', 'currentStart' => '2027-03-01T00:00:00.000Z', 'currentEnd' => '2027-03-02T00:00:00.000Z', 'activeStart' => '2027-03-01T00:00:00.000Z', 'activeEnd' => '2027-03-02T00:00:00.000Z'];

        // Ana at 10:00 into Siget: location Siget, still Ana.
        $calendar->call('onEventDropJs', [
            'event' => [...$event, 'start' => '2027-03-01T09:00:00.000Z', 'end' => '2027-03-01T09:30:00.000Z'],
            'oldEvent' => $event,
            'oldResource' => ['id' => $this->location->id],
            'newResource' => ['id' => $this->siget->id],
            'view' => $view,
            'tzOffset' => 60,
        ])->assertSchemaStateSet(['user_id' => $this->ana->id, 'location_id' => $this->siget->id, 'time' => '10:00'], 'mountedActionSchema0');

        // Within its own column (no new resource) it stays at its location.
        $calendar = Livewire::test(LocationsCalendar::class);
        $calendar->call('onEventDropJs', [
            'event' => [...$event, 'start' => '2027-03-01T13:00:00.000Z', 'end' => '2027-03-01T13:30:00.000Z'],
            'oldEvent' => $event,
            'view' => $view,
            'tzOffset' => 60,
        ])->assertSchemaStateSet(['location_id' => $this->location->id], 'mountedActionSchema0');
    });
});

it('shows Moj kalendar right below Moj dan and the calendars full width (user request 11.12.2026.)', function () {
    $rad = collect(Filament\Facades\Filament::getNavigation())
        ->first(fn ($group) => $group->getLabel() === 'Rad')
        ->getItems()->map(fn ($item) => $item->getLabel())->values()->all();

    expect(array_slice($rad, 0, 4))->toBe(['Moj dan', 'Moj kalendar', 'Kalendar – osoblje', 'Kalendar – lokacije']);

    foreach ([Calendar::class, LocationsCalendarPage::class, MyCalendarPage::class] as $page) {
        expect((new $page)->getMaxContentWidth())->toBe(Width::Full);
    }
});

it('shows a hover card with the appointment details, escaped (user request 11.12.2026.)', function () {
    $this->appointment->patient->update(['first_name' => '<b>Marko</b>', 'phone' => '091 234 5678']);
    $this->appointment->attachTag('Hitno', Tag::TYPE_APPOINTMENT);

    $calendar = Livewire::test(AppointmentsCalendar::class)->instance();
    $event = appointmentEvents($calendar->getEventsJs(fetchDay('2027-03-01')))[0];
    $card = $event['extendedProps']['tooltip'];

    expect($event['extendedProps']['time'])->toBe('09:00–09:30')
        ->and($card)->toContain('Ponedjeljak, 01.03.2027., 09:00–09:30')
        ->toContain('&lt;b&gt;Marko&lt;/b&gt; Horvat')->not->toContain('<b>Marko</b>')
        ->toContain('091 234 5678')
        ->toContain($this->service->name)
        ->toContain('Ana')
        ->toContain('Hitno')
        ->toContain('Rezerviran')
        ->toContain('fi-badge') // status, staff, location and tags as badges
        ->not->toContain('Klik otvara termin') // user request 14.12.2026.
        ->and($calendar->getEventContentJs()['_default'])->toContain('x-tooltip')->toContain('event.extendedProps.tooltip');

    // Working hours (background) have no card.
    $background = collect($calendar->getEventsJs(fetchDay('2027-03-01')))->firstWhere('display', 'background');
    expect($background['extendedProps']['tooltip'] ?? null)->toBeNull();
});

it('keeps extra fields out of the hover card (user request 14.12.2026.)', function () {
    $this->appointment->forceFill(['custom_fields' => ['1' => ['label' => 'Broj lijekova', 'value' => '5+']]])->saveQuietly();

    $card = appointmentEvents(Livewire::test(AppointmentsCalendar::class)->instance()->getEventsJs(fetchDay('2027-03-01')))[0]['extendedProps']['tooltip'];

    expect($card)->not->toContain('Broj lijekova')->not->toContain('5+');
});

describe('closed days (user request 14.12.2026.)', function () {
    $closed = fn (array $events) => collect($events)->filter(fn (array $e) => str_contains($e['classNames'], 'fts-closed'))->values();

    it('hatches a holiday in every column and a personal leave in that person\'s column', function () use ($closed) {
        ScheduleException::factory()->holiday()->create(['date_from' => '2027-03-01', 'date_until' => '2027-03-01', 'reason' => 'Blagdan']);
        ScheduleException::factory()->create(['type' => ExceptionType::Closed, 'reason' => 'Godišnji', 'user_id' => $this->ivo->id, 'location_id' => null, 'date_from' => '2027-02-28', 'date_until' => '2027-03-05', 'time_from' => null, 'time_until' => null]);

        $events = $closed(Livewire::test(AppointmentsCalendar::class)->instance()->getEventsJs(fetchDay('2027-03-01')));

        // Ivo's column: holiday and leave overlap → one block with both reasons.
        expect($events)->toHaveCount(2)
            ->and($events->firstWhere('title', 'Zatvoreno · Blagdan')['resourceIds'])->toBe([$this->ana->id])
            ->and($events->firstWhere('title', 'Zatvoreno · Godišnji, Blagdan')['resourceIds'])->toBe([$this->ivo->id])
            ->and($events[0]['display'])->toBe('background')
            ->and(substr($events[0]['start'], 11, 5))->toBe('00:00');

        // Kalendar – lokacije: the holiday closes the location, a person's leave does not.
        $byLocation = $closed(Livewire::test(LocationsCalendar::class)->instance()->getEventsJs(fetchDay('2027-03-01')));
        expect($byLocation->pluck('title')->all())->toBe(['Zatvoreno · Blagdan'])
            ->and($byLocation[0]['resourceIds'])->toBe([$this->location->id]);
    });

    it('shows a partly closed day only in those hours', function () use ($closed) {
        ScheduleException::factory()->create(['type' => ExceptionType::Closed, 'reason' => 'Sastanak', 'user_id' => null, 'location_id' => null, 'date_from' => '2027-03-01', 'date_until' => '2027-03-01', 'time_from' => '10:00', 'time_until' => '12:00']);

        $event = $closed(Livewire::test(AppointmentsCalendar::class)->instance()->getEventsJs(fetchDay('2027-03-01')))->sole();

        expect([substr($event['start'], 11, 5), substr($event['end'], 11, 5)])->toBe(['10:00', '12:00'])
            ->and($event['extendedProps']['closed'])->toBe('Zatvoreno · Sastanak');
    });

    it('shows a closed location only in its own column; the staff calendar names it', function () use ($closed) {
        $other = Location::factory()->create(['name' => 'Siget']);
        ScheduleException::factory()->create(['type' => ExceptionType::Closed, 'reason' => 'Radovi', 'user_id' => null, 'location_id' => $other->id, 'date_from' => '2027-03-01', 'date_until' => '2027-03-01', 'time_from' => null, 'time_until' => null]);

        $byLocation = $closed(Livewire::test(LocationsCalendar::class)->instance()->getEventsJs(fetchDay('2027-03-01')))->sole();
        expect($byLocation['resourceIds'])->toBe([$other->id])
            ->and($byLocation['title'])->toBe('Zatvoreno · Radovi'); // the column already says where

        $byStaff = $closed(Livewire::test(AppointmentsCalendar::class)->instance()->getEventsJs(fetchDay('2027-03-01')))->sole();
        expect($byStaff['title'])->toBe('Zatvoreno · Radovi · Siget');
    });

    it('joins overlapping closures into one block, so labels never stack (user request 14.12.2026.)', function () use ($closed) {
        $closure = fn (string $reason, ?string $from = null, ?string $until = null, string $dateUntil = '2027-03-01') => ScheduleException::factory()->create(['type' => ExceptionType::Closed, 'reason' => $reason, 'user_id' => null, 'location_id' => null, 'date_from' => '2027-03-01', 'date_until' => $dateUntil, 'time_from' => $from, 'time_until' => $until]);
        $closure('Zimski GO', dateUntil: '2027-03-02');
        $closure('Božić');
        $closure('Božić'); // same reason twice: shown once

        $events = $closed(Livewire::test(AppointmentsCalendar::class)->instance()->getEventsJs(['startStr' => '2027-03-01T00:00:00', 'endStr' => '2027-03-03T00:00:00', 'tzOffset' => 60]));

        expect($events->pluck('title')->all())->toBe(['Zatvoreno · Zimski GO, Božić', 'Zatvoreno · Zimski GO'])
            ->and($events[0]['resourceIds'])->toEqualCanonicalizing([$this->ana->id, $this->ivo->id]);

        // Partly closed hours: overlapping ones join, separate ones stay apart.
        ScheduleException::query()->delete();
        $closure('Sastanak', '09:00', '11:00');
        $closure('Edukacija', '10:00', '12:00');
        $closure('Kolegij', '14:00', '15:00');

        $hours = $closed(Livewire::test(AppointmentsCalendar::class)->instance()->getEventsJs(fetchDay('2027-03-01')))
            ->map(fn (array $e) => substr($e['start'], 11, 5).'–'.substr($e['end'], 11, 5).' '.$e['title'])->all();

        expect($hours)->toBe(['09:00–12:00 Zatvoreno · Sastanak, Edukacija', '14:00–15:00 Zatvoreno · Kolegij']);
    });

    it('marks every day of a longer closure, but never extra working hours', function () use ($closed) {
        ScheduleException::factory()->create(['type' => ExceptionType::Closed, 'reason' => 'Godišnji', 'user_id' => $this->ana->id, 'location_id' => null, 'date_from' => '2027-03-01', 'date_until' => '2027-03-03', 'time_from' => null, 'time_until' => null]);
        ScheduleException::factory()->create(['type' => ExceptionType::ExtraOpen, 'reason' => 'Dežurstvo', 'user_id' => $this->ivo->id, 'location_id' => $this->location->id, 'date_from' => '2027-03-02', 'date_until' => '2027-03-02', 'time_from' => '14:00', 'time_until' => '16:00']);

        $week = ['startStr' => '2027-03-01T00:00:00', 'endStr' => '2027-03-08T00:00:00', 'tzOffset' => 60];
        $events = $closed(Livewire::test(AppointmentsCalendar::class)->instance()->getEventsJs($week));

        expect($events->map(fn (array $e) => substr($e['start'], 0, 10))->all())->toBe(['2027-03-01', '2027-03-02', '2027-03-03'])
            ->and($events->pluck('title')->unique()->all())->toBe(['Zatvoreno · Godišnji']);
    });
});

describe('day notes (user request 14.12.2026.)', function () {
    $allDayClick = fn (string $date, string $view = 'resourceTimeGridWeek') => [
        'date' => $date.'T00:00:00.000Z',
        'allDay' => true,
        'view' => ['type' => $view, 'title' => '', 'currentStart' => '2027-03-01T00:00:00.000Z', 'currentEnd' => '2027-03-08T00:00:00.000Z', 'activeStart' => '2027-03-01T00:00:00.000Z', 'activeEnd' => '2027-03-08T00:00:00.000Z'],
        'tzOffset' => 0,
    ];

    it('opens the day\'s note from the "Bilješke" row, saves it and shows it in every column', function () use ($allDayClick) {
        Livewire::test(AppointmentsCalendar::class)
            ->call('onDateClickJs', $allDayClick('2027-03-02'))
            ->assertActionMounted('dayNote')
            ->setActionData(['body' => "Ana na edukaciji do 10:00\n<script>x</script>"])
            ->callMountedAction();

        $note = DayNote::sole();
        expect($note->date->format('Y-m-d'))->toBe('2027-03-02')
            ->and($note->user_id)->toBe($this->admin->id)
            ->and(DB::table('day_notes')->value('body'))->not->toContain('Ana'); // encrypted

        $events = collect(Livewire::test(AppointmentsCalendar::class)->instance()->getEventsJs(fetchDay('2027-03-02')))
            ->filter(fn (array $e) => str_contains($e['classNames'], 'fts-day-note'))->values();

        expect($events)->toHaveCount(1)
            ->and($events[0]['allDay'])->toBeTrue()
            ->and($events[0]['resourceIds'])->toEqualCanonicalizing([$this->ana->id, $this->ivo->id])
            ->and($events[0]['extendedProps']['note'])->toContain('&lt;script&gt;')->not->toContain('<script>')
            ->and($events[0]['startEditable'])->toBeFalse();
    });

    it('edits and deletes a note, and month clicks still start a new appointment', function () use ($allDayClick) {
        DayNote::put('2027-03-02', 'Stara bilješka', $this->ana->id);

        Livewire::test(MyCalendar::class)
            ->call('onDateClickJs', $allDayClick('2027-03-02', 'timeGridWeek'))
            ->assertActionMounted('dayNote')
            ->assertActionDataSet(['body' => 'Stara bilješka'])
            ->setActionData(['body' => ''])
            ->callMountedAction();

        expect(DayNote::count())->toBe(0)
            ->and(DayNote::withTrashed()->count())->toBe(1);

        DayNote::put('2027-03-02', 'Nova', $this->ana->id);
        expect(DayNote::sole()->body)->toBe('Nova');

        Livewire::test(AppointmentsCalendar::class)
            ->call('onDateClickJs', $allDayClick('2027-03-02', 'dayGridMonth'))
            ->assertRedirectContains('/admin/termini/');
    });

    it('shows the note on every calendar, only on its own day, and opens it with a click', function () {
        $note = DayNote::put('2027-03-02', 'Sastanak tima u 13:00', $this->ana->id);
        $notes = fn (string $widget, array $range) => collect(Livewire::test($widget)->instance()->getEventsJs($range))
            ->filter(fn (array $e) => str_contains($e['classNames'], 'fts-day-note'))->values();

        expect($notes(AppointmentsCalendar::class, fetchDay('2027-03-01')))->toBeEmpty()
            ->and($notes(LocationsCalendar::class, fetchDay('2027-03-02'))->sole()['resourceIds'])->toBe([$this->location->id])
            ->and($notes(MyCalendar::class, fetchDay('2027-03-02'))->sole()['title'])->toBe('Sastanak tima u 13:00')
            ->and($notes(AppointmentsCalendar::class, fetchDay('2027-03-02'))->sole()['extendedProps']['note'])
            ->toContain('Bilješka · 02.03.2027.')
            ->toContain('Ana');

        Livewire::test(AppointmentsCalendar::class)
            ->call('onEventClickJs', [
                'event' => ['id' => $note->id, 'title' => $note->body, 'allDay' => true, 'start' => '2027-03-02T00:00:00', 'end' => '2027-03-03T00:00:00', 'extendedProps' => $notes(AppointmentsCalendar::class, fetchDay('2027-03-02'))->sole()['extendedProps']],
                'view' => ['type' => 'resourceTimeGridWeek', 'title' => '', 'currentStart' => '2027-03-01T00:00:00.000Z', 'currentEnd' => '2027-03-08T00:00:00.000Z', 'activeStart' => '2027-03-01T00:00:00.000Z', 'activeEnd' => '2027-03-08T00:00:00.000Z'],
                'tzOffset' => 0,
            ])
            ->assertActionMounted('dayNote')
            ->assertActionDataSet(['body' => 'Sastanak tima u 13:00']);
    });

    it('rejects a forged date and never puts notes into the phone calendar feed', function () {
        Livewire::test(AppointmentsCalendar::class)
            ->call('mountAction', 'dayNote', ['note_date' => '2027-02-30'])
            ->assertStatus(404);

        DayNote::put('2027-03-01', 'Interna bilješka', $this->ana->id);
        $ics = $this->get('/kalendar/'.$this->ana->regenerateCalendarFeed().'.ics')->assertOk()->getContent();

        expect($ics)->not->toContain('Interna bilješka')
            ->and(substr_count($ics, 'BEGIN:VEVENT'))->toBe(1); // only Ana's appointment
    });

    it('brings back a deleted note on the same day instead of adding a second one', function () {
        DayNote::put('2027-03-02', 'Prva', $this->ana->id);
        DayNote::put('2027-03-02', '   ', $this->ana->id);
        $note = DayNote::put('2027-03-02', 'Druga', $this->ivo->id);

        expect(DayNote::withTrashed()->count())->toBe(1)
            ->and($note->trashed())->toBeFalse()
            ->and($note->user_id)->toBe($this->ivo->id);
    });
});

it('hides Saturdays and Sundays when switched off in the profile (user request 14.12.2026.)', function () {
    expect(Livewire::test(AppointmentsCalendar::class)->instance()->getOptions()['hiddenDays'])->toBe([]);

    Livewire::test(EditProfile::class)
        ->fillForm(['calendar_weekends' => false])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($this->admin->fresh()->calendar_weekends)->toBeFalse();
    $this->actingAs($this->admin->fresh());

    foreach ([AppointmentsCalendar::class, LocationsCalendar::class, MyCalendar::class] as $widget) {
        expect(Livewire::test($widget)->instance()->getOptions()['hiddenDays'])->toBe([0, 6]);
    }
});

it('keeps the weekend setting per person and lets it be switched back on', function () {
    $this->admin->update(['calendar_weekends' => false]);

    expect(User::factory()->create()->fresh()->calendar_weekends)->toBeTrue(); // new users see weekends

    $this->actingAs($this->ana);
    expect(Livewire::test(AppointmentsCalendar::class)->instance()->getOptions()['hiddenDays'])->toBe([]);

    $this->actingAs($this->admin->fresh());
    Livewire::test(EditProfile::class)
        ->assertSchemaStateSet(['calendar_weekends' => false])
        ->fillForm(['calendar_weekends' => true])
        ->call('save')
        ->assertHasNoFormErrors();

    $this->actingAs($this->admin->fresh());
    expect(Livewire::test(AppointmentsCalendar::class)->instance()->getOptions()['hiddenDays'])->toBe([]);
});
