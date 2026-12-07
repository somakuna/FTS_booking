<?php

use App\Enums\AppointmentSource;
use App\Enums\AppointmentStatus;
use App\Filament\Pages\Agenda;
use App\Filament\Widgets\MyDayStats;
use App\Filament\Widgets\MyTodayAppointments;
use App\Filament\Widgets\TomorrowUnconfirmed;
use App\Models\Appointment;
use App\Models\Location;
use App\Models\Patient;
use App\Models\User;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-03-01 08:00', 'Europe/Zagreb')); // Monday
    $this->me = User::factory()->create(['name' => 'Ja']);
    $this->actingAs($this->me);
    $this->patient = Patient::factory()->create(['first_name' => 'Marko', 'last_name' => 'Horvat', 'phone' => '091 234 5678']);
});

function agendaAppointment(string $start, array $attributes = []): Appointment
{
    return Appointment::factory()->at($start)->create(['patient_id' => test()->patient->id, ...$attributes]);
}

describe('agenda', function () {
    it('lists this week by day, without cancelled ones', function () {
        $today = agendaAppointment('2027-03-01 09:00');
        $late = agendaAppointment('2027-03-01 23:30'); // 22:30 UTC — grouped by the Zagreb day
        $nextWeek = agendaAppointment('2027-03-08 09:00');
        $cancelled = agendaAppointment('2027-03-02 09:00', ['status' => AppointmentStatus::Cancelled]);

        Livewire::test(Agenda::class)
            ->assertCanSeeTableRecords([$today, $late])
            ->assertCanNotSeeTableRecords([$nextWeek, $cancelled])
            ->assertSee('Ponedjeljak, 01.03.2027.')
            ->assertSee('09:00–09:30');
    });

    it('builds the print link from the filters, without patient data', function () {
        $location = Location::factory()->create();

        $url = Livewire::test(Agenda::class)
            ->filterTable('location_id', [$location->id])
            ->instance()
            ->printFilters();

        expect($url)->toBe(['from' => '2027-03-01', 'until' => '2027-03-07', 'location_ids' => [$location->id]]);
    });

    it('prints the agenda', function () {
        agendaAppointment('2027-03-01 09:00');
        agendaAppointment('2027-03-02 10:00', ['status' => AppointmentStatus::Cancelled]);

        $this->get(route('filament.admin.agenda.print', ['from' => '2027-03-01', 'until' => '2027-03-02']))
            ->assertOk()
            ->assertHeaderContains('Cache-Control', 'no-store')
            ->assertSee('Ponedjeljak, 01.03.2027.')
            ->assertSee('Horvat Marko')
            ->assertSee('091 234 5678')
            ->assertSee('09:00–09:30')
            ->assertDontSee('Utorak, 02.03.2027.');
    });

    it('requires login for the print view', function () {
        auth()->logout();

        $this->get(route('filament.admin.agenda.print'))->assertRedirect();
    });
});

describe('Moj dan', function () {
    it('opens as the admin home page', function () {
        $this->get('/admin')->assertOk()->assertSee('Moj dan');
    });

    it('shows my appointments today with quick actions', function () {
        $mine = agendaAppointment('2027-03-01 07:30', ['user_id' => $this->me->id]);
        $later = agendaAppointment('2027-03-01 11:00', ['user_id' => $this->me->id]);
        $others = agendaAppointment('2027-03-01 09:00');
        $tomorrow = agendaAppointment('2027-03-02 09:00', ['user_id' => $this->me->id]);

        Livewire::test(MyTodayAppointments::class)
            ->assertCanSeeTableRecords([$mine, $later])
            ->assertCanNotSeeTableRecords([$others, $tomorrow])
            ->assertTableActionVisible('arrived', $mine)
            ->assertTableActionVisible('noShow', $mine)     // already started
            ->assertTableActionHidden('noShow', $later)     // not yet
            ->callTableAction('arrived', $mine);

        expect($mine->fresh()->status)->toBe(AppointmentStatus::Arrived);
    });

    it('undoes "Završen" pressed by mistake with one button (user request 06.12.2026.)', function () {
        $mine = agendaAppointment('2027-03-01 07:30', ['user_id' => $this->me->id, 'status' => AppointmentStatus::PatientConfirmed, 'patient_confirmed_at' => CarbonImmutable::parse('2027-02-28 10:00')]);

        Livewire::test(MyTodayAppointments::class)
            ->assertTableActionHidden('undoVisit', $mine)
            ->callTableAction('completed', $mine)
            ->assertTableActionHidden('arrived', $mine)      // completed means arrived: no "Došao"
            ->assertTableActionVisible('undoVisit', $mine)
            ->assertTableActionHasLabel('undoVisit', 'Vrati na „Potvrdio dolazak”', $mine)
            ->callTableAction('undoVisit', $mine)
            ->assertNotified('Status: Potvrdio dolazak.');

        expect($mine->fresh()->status)->toBe(AppointmentStatus::PatientConfirmed)
            ->and($mine->fresh()->completed_at)->toBeNull();
    });

    it('lists tomorrow\'s unconfirmed appointments of all staff', function () {
        $booked = agendaAppointment('2027-03-02 09:00');
        $confirmed = agendaAppointment('2027-03-02 10:00', ['status' => AppointmentStatus::PatientConfirmed]);

        Livewire::test(TomorrowUnconfirmed::class)
            ->assertCanSeeTableRecords([$booked])
            ->assertCanNotSeeTableRecords([$confirmed])
            ->callTableAction('confirm', $booked);

        expect($booked->fresh()->status)->toBe(AppointmentStatus::PatientConfirmed);
    });

    it('counts new online bookings since yesterday', function () {
        $this->travelTo(CarbonImmutable::parse('2027-02-27 12:00', 'Europe/Zagreb'));
        agendaAppointment('2027-03-03 09:00', ['source' => AppointmentSource::Online]); // too old
        $this->travelTo(CarbonImmutable::parse('2027-02-28 00:30', 'Europe/Zagreb'));
        agendaAppointment('2027-03-03 10:00', ['source' => AppointmentSource::Online]);
        agendaAppointment('2027-03-03 11:00', ['source' => AppointmentSource::Phone]);
        $this->travelTo(CarbonImmutable::parse('2027-03-01 08:00', 'Europe/Zagreb'));

        Livewire::test(MyDayStats::class)
            ->assertSeeHtml('Nove online rezervacije od jučer')
            ->assertSeeInOrder(['Nove online rezervacije od jučer', '1']);
    });
});
