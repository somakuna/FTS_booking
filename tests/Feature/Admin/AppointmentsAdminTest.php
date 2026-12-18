<?php

use App\Enums\Actor;
use App\Enums\AppointmentSource;
use App\Enums\AppointmentStatus;
use App\Enums\FieldType;
use App\Enums\MailEvent;
use App\Events\AppointmentCreated;
use App\Events\AppointmentMoved;
use App\Filament\Resources\Appointments\Pages\BookAppointment;
use App\Filament\Resources\Appointments\Pages\ListAppointments;
use App\Filament\Resources\Appointments\Pages\ViewAppointment;
use App\Models\Appointment;
use App\Models\BookingField;
use App\Models\Location;
use App\Models\MailLog;
use App\Models\Patient;
use App\Models\Service;
use App\Models\Tag;
use App\Models\User;
use App\Models\WorkSchedule;
use App\Support\AppointmentCsv;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-02-22 08:00', 'Europe/Zagreb'));
    $this->admin = User::factory()->create();
    $this->actingAs($this->admin);

    $this->service = Service::factory()->create(['duration_minutes' => 30, 'followup_after_days' => 14]);
    $this->location = Location::factory()->create();
    $this->ana = User::factory()->create(['name' => 'Ana']);
    $this->service->locations()->attach($this->location);
    $this->service->users()->attach($this->ana);
    // Mondays 08:00–12:00
    WorkSchedule::factory()->create(['user_id' => $this->ana->id, 'location_id' => $this->location->id, 'starts_at' => '08:00', 'ends_at' => '12:00']);

    $this->patient = Patient::factory()->create(['first_name' => 'Marko', 'last_name' => 'Horvat', 'email' => 'marko@example.com']);
});

function bookingForm(array $overrides = []): array
{
    return [
        'patient_id' => test()->patient->id,
        'location_id' => test()->location->id,
        'service_id' => test()->service->id,
        'user_id' => test()->ana->id,
        'date' => '2027-03-01',
        'source' => AppointmentSource::Phone->value,
        ...$overrides,
    ];
}

it('opens the appointment pages', function () {
    $appointment = Appointment::factory()->create(['patient_id' => $this->patient->id]);

    $this->get('/admin/termini')->assertOk();
    $this->get('/admin/termini/novi')->assertOk();
    $this->get("/admin/termini/{$appointment->id}")->assertOk()->assertSee('Horvat Marko');
});

describe('manual booking', function () {
    it('offers free slots of the chosen user and books one', function () {
        Event::fake([AppointmentCreated::class]);

        Livewire::test(BookAppointment::class)
            ->fillForm(bookingForm())
            ->assertFormFieldExists('slot')
            ->fillForm(['slot' => '09:30', 'notify_patient' => true])
            ->call('create')
            ->assertHasNoFormErrors();

        $a = Appointment::sole();

        expect($a->status)->toBe(AppointmentStatus::Booked)
            ->and($a->starts_at->setTimezone('Europe/Zagreb')->format('Y-m-d H:i'))->toBe('2027-03-01 09:30')
            ->and($a->user_id)->toBe($this->ana->id)
            ->and($a->created_by)->toBe($this->admin->id)
            ->and($a->source)->toBe(AppointmentSource::Phone)
            ->and($a->outside_policy)->toBeFalse();

        Event::assertDispatched(AppointmentCreated::class, fn ($e) => $e->notifyPatient && $e->manageToken !== '');
    });

    it('books a shorter length typed by hand, offering slots that only fit it (user request 17.12.2026.)', function () {
        Appointment::factory()->at('2027-03-01 09:20', $this->service)->create(['user_id' => $this->ana->id, 'location_id' => $this->location->id]);

        Livewire::test(BookAppointment::class)
            ->fillForm(bookingForm(['slot' => '09:00']))
            ->call('create')
            ->assertHasFormErrors(['slot']); // 30 minutes do not fit before 09:20

        Livewire::test(BookAppointment::class)
            ->fillForm(bookingForm(['duration' => 20]))
            ->fillForm(['slot' => '09:00'])
            ->call('create')
            ->assertHasNoFormErrors();

        $a = Appointment::query()->latest('id')->first();

        expect($a->durationMinutes())->toBe(20)
            ->and($a->ends_at->setTimezone('Europe/Zagreb')->format('H:i'))->toBe('09:20')
            ->and($a->outside_policy)->toBeFalse();

        Livewire::test(BookAppointment::class)
            ->fillForm(bookingForm(['duration' => 2]))
            ->call('create')
            ->assertHasFormErrors(['duration' => 'min']);
    });

    it('does not offer a taken slot', function () {
        Appointment::factory()->at('2027-03-01 09:00', $this->service)->create(['user_id' => $this->ana->id, 'location_id' => $this->location->id]);

        Livewire::test(BookAppointment::class)
            ->fillForm(bookingForm(['slot' => '09:00']))
            ->call('create')
            ->assertHasFormErrors(['slot']);

        expect(Appointment::count())->toBe(1);
    });

    it('asks for a slot instead of failing on a day without free slots (bug 04.12.2026.)', function () {
        // Tuesday: no schedule, so the slot buttons are hidden
        Livewire::test(BookAppointment::class)
            ->fillForm(bookingForm(['date' => '2027-03-02']))
            ->assertSee('Nema slobodnih termina') // warning callout, like "Izvan rasporeda"
            ->call('create')
            ->assertNotified('Odaberi slobodni termin');

        expect(Appointment::count())->toBe(0);
    });

    it('requires the checkbox for a manual time outside the schedule', function () {
        $form = bookingForm(['manual_time' => true, 'time' => '14:00']);

        Livewire::test(BookAppointment::class)
            ->fillForm($form)
            ->call('create')
            ->assertHasFormErrors(['force' => 'accepted']);

        expect(Appointment::count())->toBe(0);

        Livewire::test(BookAppointment::class)
            ->fillForm([...$form, 'force' => true])
            ->call('create')
            ->assertHasNoFormErrors();

        expect(Appointment::sole()->outside_policy)->toBeTrue();
    });

    it('books a manual time inside the schedule without the checkbox', function () {
        Livewire::test(BookAppointment::class)
            ->fillForm(bookingForm(['manual_time' => true, 'time' => '10:10']))
            ->call('create')
            ->assertHasNoFormErrors();

        expect(Appointment::sole()->outside_policy)->toBeFalse();
    });

    it('stores answers to extra questions and tags', function () {
        $field = BookingField::factory()->create(['label' => 'Lijekovi', 'type' => FieldType::Text]);

        Livewire::test(BookAppointment::class)
            ->fillForm(bookingForm(['slot' => '08:00', "answers.{$field->id}" => 'Aspirin', 'tags' => ['Prvi pregled']]))
            ->call('create')
            ->assertHasNoFormErrors();

        $a = Appointment::sole();

        expect($a->custom_fields)->toBe([(string) $field->id => ['label' => 'Lijekovi', 'value' => 'Aspirin']])
            ->and($a->tagsWithType(Tag::TYPE_APPOINTMENT)->pluck('name')->all())->toBe(['Prvi pregled']);
    });

    it('never requires extra questions in the manual form, even required ones (user request 14.12.2026.)', function () {
        BookingField::factory()->create(['label' => 'Lijekovi', 'type' => FieldType::Text, 'is_required' => true]);

        Livewire::test(BookAppointment::class)
            ->fillForm(bookingForm(['slot' => '08:00']))
            ->assertSee('Neobavezno kod ručnog unosa')
            ->call('create')
            ->assertHasNoFormErrors();

        expect(Appointment::sole()->custom_fields)->toBeNull();
    });

    it('creates a new patient from the form', function () {
        Livewire::test(BookAppointment::class)
            ->callFormComponentAction('patient_id', 'createOption', data: [
                'first_name' => 'Iva',
                'last_name' => 'Kovač',
                'phone' => '091 111 2222',
            ])
            ->assertHasNoFormComponentActionErrors();

        expect(Patient::query()->latest('id')->first()->full_name)->toBe('Kovač Iva');
    });

    it('prefills a follow-up from the previous appointment', function () {
        $previous = Appointment::factory()->at('2027-03-01 09:00', $this->service)->create([
            'patient_id' => $this->patient->id,
            'user_id' => $this->ana->id,
            'location_id' => $this->location->id,
        ]);

        Livewire::withQueryParams(['followup' => $previous->id])
            ->test(BookAppointment::class)
            ->assertSchemaStateSet([
                'patient_id' => $this->patient->id,
                'service_id' => $this->service->id,
                'user_id' => $this->ana->id,
                'followup_of_id' => $previous->id,
                'date' => '2027-03-15',
            ]);
    });
});

describe('appointment actions', function () {
    beforeEach(function () {
        $this->appointment = Appointment::factory()->at('2027-03-01 09:00', $this->service)->create([
            'patient_id' => $this->patient->id,
            'user_id' => $this->ana->id,
            'location_id' => $this->location->id,
        ]);
    });

    it('shows only actions allowed for the status', function () {
        Livewire::test(ViewAppointment::class, ['record' => $this->appointment->id])
            ->assertActionVisible('confirm')
            ->assertActionVisible('cancel')
            ->assertActionVisible('move')
            ->assertActionHidden('noShow') // not started yet
            ->assertActionHidden('restore');
    });

    it('changes the status through transitionTo', function () {
        Livewire::test(ViewAppointment::class, ['record' => $this->appointment->id])
            ->callAction('confirm');

        expect($this->appointment->fresh()->status)->toBe(AppointmentStatus::PatientConfirmed);
    });

    it('cancels with a reason', function () {
        Livewire::test(ViewAppointment::class, ['record' => $this->appointment->id])
            ->callAction('cancel', data: ['reason' => 'Bolest djelatnika', 'notify_patient' => true]);

        $a = $this->appointment->fresh();

        expect($a->status)->toBe(AppointmentStatus::Cancelled)
            ->and($a->cancellation_reason)->toBe('Bolest djelatnika');
    });

    it('changes the end by hand: shorter frees the rest, longer over a taken time needs the checkbox (user request 17.12.2026.)', function () {
        $this->appointment->transitionTo(AppointmentStatus::PatientConfirmed);
        $page = fn () => Livewire::test(ViewAppointment::class, ['record' => $this->appointment->id]);

        $page()->mountAction('changeEnd')->assertSchemaStateSet(['end' => '09:30'], 'mountedActionSchema0');

        $page()->callAction('changeEnd', data: ['end' => '09:00'])->assertHasFormErrors(['end']);
        $page()->callAction('changeEnd', data: ['end' => '09:15'])->assertHasNoFormErrors()->assertNotified('Kraj termina: 09:15.');

        $a = $this->appointment->fresh();
        expect($a->status)->toBe(AppointmentStatus::PatientConfirmed)
            ->and($a->ends_at->setTimezone('Europe/Zagreb')->format('H:i'))->toBe('09:15');

        $page()->assertSee('(15 min, usluga 30 min)');

        Appointment::factory()->at('2027-03-01 09:30', $this->service)->create(['user_id' => $this->ana->id, 'location_id' => $this->location->id]);

        $page()->callAction('changeEnd', data: ['end' => '09:45'])->assertHasFormErrors(['force' => 'accepted']);
        $page()->callAction('changeEnd', data: ['end' => '09:45', 'force' => true])->assertHasNoFormErrors();

        expect($this->appointment->fresh()->outside_policy)->toBeTrue();

        $this->appointment->fresh()->transitionTo(AppointmentStatus::Cancelled);
        $page()->assertActionHidden('changeEnd');
    });

    it('rings the bell of the assigned staff member when someone else confirms or cancels, without patient data (user request 17.12.2026.)', function () {
        $this->admin->update(['name' => 'Marta']);
        $page = fn () => Livewire::test(ViewAppointment::class, ['record' => $this->appointment->id]);

        $page()->callAction('confirm');
        $page()->callAction('cancel', data: ['reason' => 'Pacijent bolestan', 'notify_patient' => false]);

        $notifications = $this->ana->notifications()->oldest()->get();
        $data = json_encode($notifications->pluck('data'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        // Same created_at (frozen time): order is up to the database.
        expect($notifications->pluck('data.title')->all())->toEqualCanonicalizing(['Pacijent potvrdio dolazak', 'Termin je otkazan'])
            ->and($notifications->first()->data['body'])->toBe('Marta · termin 01.03.2027. 09:00 · '.$this->service->name)
            ->and($data)->toContain('/admin/termini/'.$this->appointment->id)
            ->not->toContain('Marko')->not->toContain('Horvat')->not->toContain('bolestan')
            ->and($this->admin->notifications()->count())->toBe(0);
    });

    it('rings no bell when the assigned staff member does it, the patient does it by link, or for an undo', function () {
        $this->actingAs($this->ana);
        Livewire::test(ViewAppointment::class, ['record' => $this->appointment->id])->callAction('confirm');
        $this->appointment->refresh()->transitionTo(AppointmentStatus::Cancelled);

        expect($this->ana->notifications()->count())->toBe(0);

        // Someone else: the patient's own link (mail, not the bell), arrival and its undo.
        $this->actingAs($this->admin);
        $other = Appointment::factory()->at('2027-03-01 10:00', $this->service)->create(['patient_id' => $this->patient->id, 'user_id' => $this->ana->id, 'location_id' => $this->location->id]);
        $other->transitionTo(AppointmentStatus::PatientConfirmed, Actor::Patient);
        $other->transitionTo(AppointmentStatus::Arrived);
        $other->undoVisitStatus();

        expect($other->fresh()->status)->toBe(AppointmentStatus::PatientConfirmed)
            ->and($this->ana->notifications()->count())->toBe(0);
    });

    it('rings once per appointment cancelled in bulk, not for inactive staff', function () {
        $second = Appointment::factory()->at('2027-03-01 10:00', $this->service)->create(['patient_id' => $this->patient->id, 'user_id' => $this->ana->id, 'location_id' => $this->location->id]);
        $ivo = User::factory()->create(['is_active' => false]);
        $third = Appointment::factory()->at('2027-03-01 11:00', $this->service)->create(['patient_id' => $this->patient->id, 'user_id' => $ivo->id, 'location_id' => $this->location->id]);

        Livewire::test(ListAppointments::class)
            ->callTableBulkAction('bulkCancel', [$this->appointment, $second, $third], data: ['notify_patient' => false]);

        expect($third->fresh()->status)->toBe(AppointmentStatus::Cancelled)
            ->and($this->ana->notifications()->count())->toBe(2)
            ->and($ivo->notifications()->count())->toBe(0);
    });

    it('moves to a free time and asks for the checkbox outside the schedule', function () {
        Event::fake([AppointmentMoved::class]);

        Livewire::test(ViewAppointment::class, ['record' => $this->appointment->id])
            ->callAction('move', data: ['date' => '2027-03-01', 'time' => '11:00', 'notify_patient' => true])
            ->assertHasNoFormErrors();

        expect($this->appointment->fresh()->starts_at->setTimezone('Europe/Zagreb')->format('H:i'))->toBe('11:00');
        Event::assertDispatched(AppointmentMoved::class, fn ($e) => $e->notifyPatient);

        Livewire::test(ViewAppointment::class, ['record' => $this->appointment->id])
            ->callAction('move', data: ['date' => '2027-03-01', 'time' => '13:00'])
            ->assertHasFormErrors(['force' => 'accepted']);

        expect($this->appointment->fresh()->starts_at->setTimezone('Europe/Zagreb')->format('H:i'))->toBe('11:00');
    });

    it('changes the staff member, same time and location', function () {
        $ivo = User::factory()->create(['name' => 'Ivo']);
        $marta = User::factory()->create(['name' => 'Marta']);
        $this->service->users()->attach([$ivo->id, $marta->id]);
        WorkSchedule::factory()->create(['user_id' => $ivo->id, 'location_id' => $this->location->id, 'starts_at' => '08:00', 'ends_at' => '12:00']);
        $start = $this->appointment->starts_at;

        // Marta has no schedule that day: needs the checkbox.
        Livewire::test(ViewAppointment::class, ['record' => $this->appointment->id])
            ->mountAction('changeUser')
            ->setActionData(['user_id' => $marta->id])
            ->callMountedAction()
            ->assertHasFormErrors(['force' => 'accepted']);

        Livewire::test(ViewAppointment::class, ['record' => $this->appointment->id])
            ->callAction('changeUser', data: ['user_id' => $ivo->id])
            ->assertHasNoFormErrors();

        $a = $this->appointment->fresh();
        expect($a->user_id)->toBe($ivo->id)
            ->and($a->starts_at->equalTo($start))->toBeTrue()
            ->and($a->location_id)->toBe($this->location->id);
    });

    it('takes the time from the calendar drop', function () {
        Livewire::test(ViewAppointment::class, ['record' => $this->appointment->id])
            ->mountAction('move', ['start' => '2027-03-01T10:30:00+01:00'])
            ->assertSchemaStateSet(['date' => '2027-03-01', 'time' => '10:30'], 'mountedActionSchema0');
    });

    it('restores a cancelled appointment', function () {
        $this->appointment->transitionTo(AppointmentStatus::Cancelled);

        Livewire::test(ViewAppointment::class, ['record' => $this->appointment->id])
            ->assertActionHidden('cancel')
            ->callAction('restore');

        expect($this->appointment->fresh()->status)->toBe(AppointmentStatus::Booked);
    });

    it('edits tags', function () {
        Livewire::test(ViewAppointment::class, ['record' => $this->appointment->id])
            ->callAction('tags', data: ['tags' => ['Hitno']]);

        expect($this->appointment->tagsWithType(Tag::TYPE_APPOINTMENT)->pluck('name')->all())->toBe(['Hitno']);
    });
});

describe('appointments table', function () {
    it('searches by patient through PatientSearch', function () {
        $mine = Appointment::factory()->create(['patient_id' => $this->patient->id]);
        $other = Appointment::factory()->create(['patient_id' => Patient::factory()->create(['first_name' => 'Ivana', 'last_name' => 'Babić'])->id]);

        Livewire::test(ListAppointments::class)
            ->searchTable('horv')
            ->assertCanSeeTableRecords([$mine])
            ->assertCanNotSeeTableRecords([$other]);
    });

    it('hides past appointments by default', function () {
        $past = Appointment::factory()->at('2027-02-01 09:00')->create();
        $future = Appointment::factory()->at('2027-03-01 09:00')->create();

        Livewire::test(ListAppointments::class)
            ->assertCanSeeTableRecords([$future])
            ->assertCanNotSeeTableRecords([$past]);
    });

    it('changes status in bulk and skips the ones not allowed', function () {
        $booked = Appointment::factory()->at('2027-02-22 07:00')->create();
        $cancelled = Appointment::factory()->at('2027-02-22 07:30')->status(AppointmentStatus::Cancelled)->create();

        Livewire::test(ListAppointments::class)
            ->filterTable('period', ['from' => '2027-02-22'])
            ->filterTable('status', [AppointmentStatus::Booked->value, AppointmentStatus::Cancelled->value])
            ->callTableBulkAction('bulkStatus', [$booked, $cancelled], data: ['status' => AppointmentStatus::Arrived->value]);

        expect($booked->fresh()->status)->toBe(AppointmentStatus::Arrived)
            ->and($cancelled->fresh()->status)->toBe(AppointmentStatus::Cancelled);
    });

    it('moves many appointments to another staff member and reports the skipped ones', function () {
        $ivo = User::factory()->create(['name' => 'Ivo']);
        $this->service->users()->attach($ivo);
        WorkSchedule::factory()->create(['user_id' => $ivo->id, 'location_id' => $this->location->id, 'starts_at' => '08:00', 'ends_at' => '10:00']);
        $make = fn (string $time) => Appointment::factory()->at("2027-03-01 {$time}", $this->service)->create(['user_id' => $this->ana->id, 'location_id' => $this->location->id]);
        [$a, $b, $late] = [$make('08:00'), $make('09:00'), $make('11:00')]; // Ivo works only until 10:00

        Livewire::test(ListAppointments::class)
            ->filterTable('period', ['from' => '2027-03-01', 'until' => '2027-03-01'])
            ->callTableBulkAction('bulkChangeUser', [$a, $b, $late], data: ['user_id' => $ivo->id])
            ->assertNotified('Prebačeno na Ivo: 2');

        expect($a->fresh()->user_id)->toBe($ivo->id)
            ->and($b->fresh()->user_id)->toBe($ivo->id)
            ->and($late->fresh()->user_id)->toBe($this->ana->id);
    });

    it('exports CSV without formulas and logs the export', function () {
        Appointment::factory()->at('2027-03-01 09:00', $this->service)->create([
            'patient_id' => Patient::factory()->create(['first_name' => '=HYPERLINK("x")', 'last_name' => 'Test', 'phone' => '+385 91 123'])->id,
        ]);

        $out = fopen('php://memory', 'w+');
        AppointmentCsv::write($out, Appointment::query()->orderBy('starts_at'));
        rewind($out);
        $csv = stream_get_contents($out);

        expect($csv)->toContain('Datum;Vrijeme;Pacijent')
            ->toContain('01.03.2027.;09:00;"Test =HYPERLINK(""x"")"')
            ->toContain("'+385 91 123");

        Livewire::test(ListAppointments::class)->callAction('exportCsv')->assertFileDownloaded();

        expect(Activity::query()->where('log_name', 'export')->sole()->properties['rows'])->toBe(1);
    });
});

describe('manual confirmation of an online booking (user request 04.12.2026.)', function () {
    beforeEach(function () {
        Mail::fake();
        $this->pending = Appointment::factory()->at('2027-03-01 09:00', $this->service)
            ->pendingUntil(CarbonImmutable::parse('2027-02-22 09:00', 'Europe/Zagreb'))
            ->create(['patient_id' => $this->patient->id, 'user_id' => $this->ana->id, 'location_id' => $this->location->id]);
    });

    it('confirms by hand: booked, patient mail on request, bell for the staff member', function () {
        Livewire::test(ViewAppointment::class, ['record' => $this->pending->id])
            ->assertActionVisible('verify')
            ->assertActionHidden('restore')
            ->assertActionHidden('confirm')
            ->callAction('verify', data: ['notify_patient' => true])
            ->assertNotified('Rezervacija je potvrđena.');

        $a = $this->pending->fresh();

        expect($a->status)->toBe(AppointmentStatus::Booked)
            ->and($a->verified_at)->not->toBeNull()
            ->and($a->outside_policy)->toBeFalse()
            ->and(MailLog::query()->where('event', MailEvent::Booked->value)->count())->toBe(1)
            ->and($this->ana->notifications()->count())->toBe(1); // admin confirmed Ana's booking

        Livewire::test(ViewAppointment::class, ['record' => $a->id])->assertActionHidden('verify');
    });

    it('sends nothing when the patient mail is off and the staff member confirms their own booking', function () {
        $this->actingAs($this->ana);

        Livewire::test(ViewAppointment::class, ['record' => $this->pending->id])
            ->callAction('verify', data: ['notify_patient' => false]);

        expect($this->pending->fresh()->status)->toBe(AppointmentStatus::Booked)
            ->and(MailLog::query()->where('event', MailEvent::Booked->value)->count())->toBe(0)
            ->and($this->ana->notifications()->count())->toBe(0);
    });

    it('confirms an expired booking, with the checkbox when the slot was taken meanwhile', function () {
        $this->pending->transitionTo(AppointmentStatus::Expired, Actor::System);
        Appointment::factory()->at('2027-03-01 09:00', $this->service)->create(['user_id' => $this->ana->id, 'location_id' => $this->location->id]);

        Livewire::test(ViewAppointment::class, ['record' => $this->pending->id])
            ->callAction('verify', data: ['notify_patient' => false])
            ->assertHasActionErrors(['force' => 'accepted']);

        expect($this->pending->fresh()->status)->toBe(AppointmentStatus::Expired);

        Livewire::test(ViewAppointment::class, ['record' => $this->pending->id])
            ->callAction('verify', data: ['notify_patient' => false, 'force' => true]);

        $a = $this->pending->fresh();
        expect($a->status)->toBe(AppointmentStatus::Booked)
            ->and($a->outside_policy)->toBeTrue();
    });
});
