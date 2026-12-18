<?php

use App\Actions\Appointments\ChangeAppointmentEnd;
use App\Actions\Appointments\CreateAppointment;
use App\Actions\Appointments\MoveAppointment;
use App\Enums\AppointmentSource;
use App\Filament\Resources\Appointments\Pages\BookAppointment;
use App\Filament\Resources\Appointments\Pages\ListAppointments;
use App\Filament\Resources\Appointments\Pages\ViewAppointment;
use App\Models\Appointment;
use App\Models\Location;
use App\Models\Patient;
use App\Models\Service;
use App\Models\User;
use App\Models\WorkSchedule;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

/*
 * Bell for the staff member when someone else books, moves, reassigns,
 * shortens, confirms, cancels or restores their appointment
 * (user requests 17. and 18.12.2026., docs/06-admin.md → Obavijesti).
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-02-22 08:00', 'Europe/Zagreb'));
    $this->marta = User::factory()->create(['name' => 'Marta']);
    $this->actingAs($this->marta);

    $this->service = Service::factory()->create(['name' => 'Vježbanje', 'duration_minutes' => 30]);
    $this->location = Location::factory()->create(['name' => 'Siget']);
    $this->ana = User::factory()->create(['name' => 'Ana']);
    $this->ivo = User::factory()->create(['name' => 'Ivo']);
    $this->service->locations()->attach($this->location);
    $this->service->users()->attach([$this->ana->id, $this->ivo->id]);

    foreach ([$this->ana, $this->ivo] as $user) {
        WorkSchedule::factory()->create(['user_id' => $user->id, 'location_id' => $this->location->id, 'starts_at' => '08:00', 'ends_at' => '12:00']);
    }

    $this->patient = Patient::factory()->create(['first_name' => 'Marko', 'last_name' => 'Horvat']);
    $this->appointment = Appointment::factory()->at('2027-03-01 09:00', $this->service)->create([
        'patient_id' => $this->patient->id,
        'user_id' => $this->ana->id,
        'location_id' => $this->location->id,
    ]);
});

/**
 * Title + body. Time is frozen in these tests, so the bells share
 * created_at and their order is up to the database: compare with
 * toEqualCanonicalizing when there are several.
 *
 * @return list<array{0: string, 1: string}>
 */
function bells(User $user): array
{
    return $user->notifications()->oldest()->get()
        ->map(fn ($n) => [$n->data['title'], $n->data['body']])
        ->all();
}

function noPatientData(User $user): void
{
    expect(json_encode($user->notifications()->pluck('data'), JSON_UNESCAPED_UNICODE))
        ->not->toContain('Marko')->not->toContain('Horvat');
}

it('rings for a manual booking by someone else, not for one\'s own or an online booking', function () {
    Livewire::test(BookAppointment::class)
        ->fillForm([
            'patient_id' => $this->patient->id,
            'location_id' => $this->location->id,
            'service_id' => $this->service->id,
            'user_id' => $this->ana->id,
            'date' => '2027-03-01',
            'source' => AppointmentSource::Phone->value,
        ])
        ->fillForm(['slot' => '10:00'])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(bells($this->ana))->toBe([['Novi termin', 'Marta · termin 01.03.2027. 10:00 · Vježbanje · Siget']]);
    noPatientData($this->ana);

    $this->actingAs($this->ana);
    app(CreateAppointment::class)($this->patient, $this->service, $this->location, CarbonImmutable::parse('2027-03-01 11:00', 'Europe/Zagreb'), AppointmentSource::Phone, user: $this->ana, createdBy: $this->ana);
    // Online: the bell comes only once the patient verifies it ("Nova online rezervacija").
    app(CreateAppointment::class)($this->patient, $this->service, $this->location, CarbonImmutable::parse('2027-03-01 11:30', 'Europe/Zagreb'), AppointmentSource::Online, user: $this->ana);

    expect($this->ana->notifications()->count())->toBe(1);
});

it('rings for a move, a new end, a cancellation and a restore by someone else', function () {
    $page = fn () => Livewire::test(ViewAppointment::class, ['record' => $this->appointment->id]);

    $page()->callAction('move', data: ['date' => '2027-03-01', 'time' => '11:00'])->assertHasNoFormErrors();
    $page()->callAction('changeEnd', data: ['end' => '11:20'])->assertHasNoFormErrors();
    $page()->callAction('cancel', data: ['reason' => 'Bolest', 'notify_patient' => false]);
    $page()->callAction('restore');

    expect(bells($this->ana))->toEqualCanonicalizing([
        ['Termin je premješten', 'Marta · termin 01.03.2027. 09:00 → 01.03.2027. 11:00 · Vježbanje · Siget'],
        ['Promijenjen kraj termina', 'Marta · termin 01.03.2027. 11:00 · kraj 11:30 → 11:20 · Vježbanje'],
        ['Termin je otkazan', 'Marta · termin 01.03.2027. 11:00 · Vježbanje'],
        ['Otkazani termin je vraćen', 'Marta · termin 01.03.2027. 11:00 · Vježbanje'],
    ]);
    noPatientData($this->ana);
    expect($this->marta->notifications()->count())->toBe(0);
});

it('rings nothing for one\'s own changes, without a logged-in user, or when nothing changed', function () {
    $this->actingAs($this->ana);
    $page = fn () => Livewire::test(ViewAppointment::class, ['record' => $this->appointment->id]);
    $page()->callAction('move', data: ['date' => '2027-03-01', 'time' => '11:00']);
    $page()->callAction('changeEnd', data: ['end' => '11:20']);

    // Saved without a change (same time, staff and location; same end).
    $this->actingAs($this->marta);
    $a = $this->appointment->fresh();
    app(MoveAppointment::class)($a, $a->starts_at);
    app(ChangeAppointmentEnd::class)($a, $a->ends_at);

    auth()->logout();
    app(MoveAppointment::class)($a->fresh(), CarbonImmutable::parse('2027-03-01 10:00', 'Europe/Zagreb'));

    expect($this->ana->notifications()->count())->toBe(0);
});

it('rings both the new and the previous staff member when the appointment changes hands', function () {
    Livewire::test(ViewAppointment::class, ['record' => $this->appointment->id])
        ->callAction('changeUser', data: ['user_id' => $this->ivo->id])
        ->assertHasNoFormErrors();

    expect(bells($this->ivo))->toBe([['Preuzet termin', 'Marta · termin 01.03.2027. 09:00 · Vježbanje · Siget · prije: Ana']])
        ->and(bells($this->ana))->toBe([['Termin je prebačen drugom djelatniku', 'Marta · termin 01.03.2027. 09:00 · Vježbanje · sada: Ivo']]);

    // Ivo hands it back himself: only Ana hears about it.
    $this->actingAs($this->ivo);
    app(MoveAppointment::class)($this->appointment->fresh(), CarbonImmutable::parse('2027-03-01 10:00', 'Europe/Zagreb'), $this->ana);

    expect($this->ivo->notifications()->count())->toBe(1)
        ->and(bells($this->ana))->toHaveCount(2)->toContain(['Preuzet termin', 'Ivo · termin 01.03.2027. 10:00 · Vježbanje · Siget · prije: Ivo']);
});

it('rings once per person when many appointments change hands', function () {
    $petra = User::factory()->create(['name' => 'Petra']);
    $inactive = User::factory()->create(['name' => 'Zoran', 'is_active' => false]);
    $records = collect([
        $this->appointment,
        Appointment::factory()->at('2027-03-01 10:00', $this->service)->create(['user_id' => $this->ana->id, 'location_id' => $this->location->id]),
        Appointment::factory()->at('2027-03-08 09:00', $this->service)->create(['user_id' => $this->ana->id, 'location_id' => $this->location->id]),
        Appointment::factory()->at('2027-03-01 11:00', $this->service)->create(['user_id' => $petra->id, 'location_id' => $this->location->id]),
        Appointment::factory()->at('2027-03-01 08:00', $this->service)->create(['user_id' => $inactive->id, 'location_id' => $this->location->id]),
    ]);

    Livewire::test(ListAppointments::class)
        ->callTableBulkAction('bulkChangeUser', $records, data: ['user_id' => $this->ivo->id])
        ->assertNotified('Prebačeno na Ivo: 5');

    expect(bells($this->ivo))->toBe([['Preuzeto termina: 5', 'Marta · 01.03.2027. – 08.03.2027. · prije: Ana, Petra, Zoran']])
        ->and(bells($this->ana))->toBe([['Termini prebačeni drugom djelatniku: 3', 'Marta · 01.03.2027. – 08.03.2027. · sada: Ivo']])
        ->and(bells($petra))->toBe([['Termin je prebačen drugom djelatniku', 'Marta · termin 01.03.2027. 11:00 · Vježbanje · sada: Ivo']])
        ->and($inactive->notifications()->count())->toBe(0);
});

it('keeps the relations of a moved appointment current', function () {
    $a = Appointment::with(['user', 'location'])->find($this->appointment->id);

    app(MoveAppointment::class)($a, $a->starts_at, $this->ivo);

    expect($a->user->is($this->ivo))->toBeTrue();
});
