<?php

use App\Enums\AppointmentStatus;
use App\Filament\Widgets\AppointmentsCalendar;
use App\Filament\Widgets\MyCalendar;
use App\Models\Appointment;
use App\Models\Location;
use App\Models\Patient;
use App\Models\Service;
use App\Models\User;
use App\Models\WorkSchedule;
use Carbon\CarbonImmutable;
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

it('opens both calendar pages', function () {
    $this->get('/admin/kalendar')->assertOk();
    $this->get('/admin/moj-kalendar')->assertOk();
});

it('shows appointments in Zagreb time in the column of the user', function () {
    $events = Livewire::test(AppointmentsCalendar::class)->instance()->getEventsJs(fetchDay('2027-03-01'));

    expect($events)->toHaveCount(1)
        ->and($events[0]['title'])->toBe('Horvat M. · '.$this->service->name)
        ->and($events[0]['start'])->toBe('2027-03-01T09:00:00+01:00')
        ->and($events[0]['resourceIds'])->toBe([$this->ana->id])
        ->and($events[0]['backgroundColor'])->toBe('#dc2626')
        ->and($events[0]['extendedProps']['url'])->toEndWith("/admin/termini/{$this->appointment->id}");

    expect(Livewire::test(AppointmentsCalendar::class)->instance()->getEventsJs(fetchDay('2027-03-02')))->toBe([]);
});

it('marks the status in the corner (CSS class) and shows a legend', function () {
    $event = Livewire::test(AppointmentsCalendar::class)->instance()->getEventsJs(fetchDay('2027-03-01'))[0];

    expect($event['classNames'])->toBe('fts-status fts-status-booked');

    // Legend above the calendar (user request 03.12.2026.)
    $this->get('/admin/kalendar')
        ->assertSee('fts-status-legend-mark fts-status-no_show', false)->assertSee('Nije došao')
        ->assertSeeInOrder(['fts-status-legend-mark', 'Widgets\AppointmentsCalendar'], false);
    $this->get('/admin/moj-kalendar')->assertSeeInOrder(['fts-status-legend-mark', 'Widgets\MyCalendar'], false);
});

it('opens an appointment on click (event click enabled, url in the same tab)', function () {
    $calendar = Livewire::test(AppointmentsCalendar::class)->instance();
    $event = $calendar->getEventsJs(fetchDay('2027-03-01'))[0];

    expect($calendar->isEventClickEnabled())->toBeTrue()
        ->and(Livewire::test(MyCalendar::class)->instance()->isEventClickEnabled())->toBeTrue()
        ->and($event['extendedProps']['url_target'] ?? null)->toBe('_self');
});

it('hides cancelled appointments unless filtered for and locks them against dragging', function () {
    $this->appointment->transitionTo(AppointmentStatus::Cancelled);

    $calendar = Livewire::test(AppointmentsCalendar::class);
    expect($calendar->instance()->getEventsJs(fetchDay('2027-03-01')))->toBe([]);

    $calendar->callAction('filters', data: ['statuses' => [AppointmentStatus::Cancelled->value], 'color_by' => 'service']);
    $events = $calendar->instance()->getEventsJs(fetchDay('2027-03-01'));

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
    $event = $calendar->instance()->getEventsJs(fetchDay('2027-03-01'))[0];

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

it('shows only my appointments in Moj kalendar', function () {
    Appointment::factory()->at('2027-03-01 10:00', $this->service)->create(['user_id' => $this->admin->id, 'location_id' => $this->location->id]);

    $calendar = Livewire::test(MyCalendar::class);
    $events = $calendar->instance()->getEventsJs(fetchDay('2027-03-01'));

    expect($events)->toHaveCount(1)
        ->and($events[0]['start'])->toBe('2027-03-01T10:00:00+01:00');

    // a staff filter cannot widen it
    $calendar->set('filters', ['user_ids' => [$this->ana->id]]);
    expect($calendar->instance()->getEventsJs(fetchDay('2027-03-01')))->toHaveCount(1);
});
