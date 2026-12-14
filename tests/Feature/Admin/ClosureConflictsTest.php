<?php

use App\Enums\AppointmentStatus;
use App\Enums\ExceptionType;
use App\Enums\MailEvent;
use App\Filament\Resources\Appointments\Pages\ListAppointments;
use App\Filament\Resources\ScheduleExceptions\Pages\CreateScheduleException;
use App\Filament\Resources\ScheduleExceptions\Pages\EditScheduleException;
use App\Filament\Resources\ScheduleExceptions\ScheduleExceptionResource;
use App\Models\Appointment;
use App\Models\Location;
use App\Models\MailLog;
use App\Models\Patient;
use App\Models\ScheduleException;
use App\Models\Service;
use App\Models\User;
use App\Models\WorkSchedule;
use App\Services\Availability\AvailabilityService;
use App\Services\Availability\ClosureConflicts;
use Carbon\CarbonImmutable;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;

/** Closing time (sick leave) over existing appointments — user request 05.12.2026. */
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-02-20 10:00', 'Europe/Zagreb'));
    $this->actingAs(User::factory()->create());

    $this->marica = User::factory()->create(['name' => 'Marica']);
    $this->ivica = User::factory()->create(['name' => 'Ivica']);
    $this->runjaninova = Location::factory()->create(['name' => 'Runjaninova']);
    $this->siget = Location::factory()->create(['name' => 'Siget']);
    $service = Service::factory()->create(['duration_minutes' => 30, 'buffer_before_minutes' => 0, 'buffer_after_minutes' => 0]);

    $at = fn (string $start, User $user, Location $location, array $state = []) => Appointment::factory()
        ->for(Patient::factory()->create(['first_name' => 'Marko', 'last_name' => 'Horvat']))
        ->for($user)->for($location)
        ->at($start, $service)
        ->create($state);

    $this->morning = $at('2027-03-01 09:00', $this->marica, $this->runjaninova);
    $this->afternoon = $at('2027-03-01 15:00', $this->marica, $this->siget);
    $this->nextDay = $at('2027-03-02 09:00', $this->marica, $this->runjaninova);
    $this->otherStaff = $at('2027-03-01 09:00', $this->ivica, $this->runjaninova);
    $this->cancelled = $at('2027-03-01 11:00', $this->marica, $this->runjaninova, ['status' => AppointmentStatus::Cancelled]);
    $this->pending = $at('2027-03-01 12:00', $this->marica, $this->runjaninova, ['status' => AppointmentStatus::PendingVerification, 'verification_expires_at' => CarbonImmutable::parse('2027-02-20 11:00')]);
    $this->expiredPending = $at('2027-03-01 13:00', $this->marica, $this->runjaninova, ['status' => AppointmentStatus::PendingVerification, 'verification_expires_at' => CarbonImmutable::parse('2027-02-20 09:00')]);
});

function conflicts(array $closure): array
{
    return app(ClosureConflicts::class)->find($closure)->modelKeys();
}

it('finds the active appointments of that person in the closed days', function () {
    expect(conflicts(['date_from' => '2027-03-01', 'user_id' => test()->marica->id]))
        ->toEqualCanonicalizing([test()->morning->id, test()->afternoon->id, test()->pending->id]);

    // Several days, everyone.
    expect(conflicts(['date_from' => '2027-03-01', 'date_until' => '2027-03-02']))
        ->toEqualCanonicalizing([test()->morning->id, test()->afternoon->id, test()->nextDay->id, test()->otherStaff->id, test()->pending->id]);
});

it('respects the hours and the location of the closure', function () {
    // Afternoon only: 14:00–18:00.
    expect(conflicts(['date_from' => '2027-03-01', 'time_from' => '14:00', 'time_until' => '18:00', 'user_id' => test()->marica->id]))
        ->toBe([test()->afternoon->id]);

    // 09:15–10:00 overlaps the 09:00–09:30 appointment.
    expect(conflicts(['date_from' => '2027-03-01', 'time_from' => '09:15', 'time_until' => '10:00', 'user_id' => test()->marica->id]))
        ->toBe([test()->morning->id]);

    expect(conflicts(['date_from' => '2027-03-01', 'user_id' => test()->marica->id, 'location_id' => test()->siget->id]))
        ->toBe([test()->afternoon->id]);
});

it('warns in the form before saving and lists the appointments', function () {
    Livewire::test(CreateScheduleException::class)
        ->fillForm([
            'type' => ExceptionType::Closed->value,
            'reason' => 'Bolovanje',
            'date_from' => '2027-03-01',
            'user_ids' => [$this->marica->id],
        ])
        ->assertSee('Termini u tom razdoblju: 3')
        ->assertSee('01.03.2027. 09:00 · Horvat M. · Marica · Runjaninova')
        ->assertSee('Riješi termine')
        // Extra opening hours never conflict.
        ->fillForm(['type' => ExceptionType::ExtraOpen->value])
        ->assertDontSee('Termini u tom razdoblju');
});

it('closes several people at once, one exception each (user request 14.12.2026.)', function () {
    $petra = User::factory()->create(['name' => 'Petra']);

    Livewire::test(CreateScheduleException::class)
        ->fillForm([
            'type' => ExceptionType::Closed->value,
            'reason' => 'Godišnji',
            'date_from' => '2027-03-01',
            'user_ids' => [$this->marica->id, $this->ivica->id],
        ])
        ->assertSee('Termini u tom razdoblju:')
        ->call('create')
        ->assertHasNoFormErrors()
        ->assertNotified('U zatvorenom vremenu ima termina (Marica): 3')
        ->assertRedirect(ScheduleExceptionResource::getUrl('index'));

    expect(ScheduleException::query()->where('reason', 'Godišnji')->pluck('user_id')->sort()->values()->all())
        ->toBe(collect([$this->marica->id, $this->ivica->id])->sort()->values()->all())
        ->and(ScheduleException::query()->where('user_id', $petra->id)->exists())->toBeFalse();

    // Nobody picked = everyone, a single exception as before.
    Livewire::test(CreateScheduleException::class)
        ->fillForm(['type' => ExceptionType::Closed->value, 'reason' => 'Božić', 'date_from' => '2027-12-25'])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(ScheduleException::query()->where('reason', 'Božić')->sole()->user_id)->toBeNull();
});

it('closes only the people picked: the one left out stays bookable (user request 14.12.2026.)', function () {
    $petra = User::factory()->create(['name' => 'Petra']);
    foreach ([$this->ivica, $petra] as $user) {
        WorkSchedule::factory()->create(['user_id' => $user->id, 'location_id' => $this->siget->id]); // Monday 08–14
    }

    Livewire::test(CreateScheduleException::class)
        ->fillForm([
            'type' => ExceptionType::Closed->value,
            'reason' => 'Edukacija',
            'date_from' => '2027-03-08',
            'date_until' => '2027-03-12',
            'user_ids' => [$this->marica->id, $this->ivica->id],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $free = fn (User $user) => app(AvailabilityService::class)->freeIntervals($user, $this->siget, '2027-03-08')->isEmpty();

    expect($free($this->ivica))->toBeTrue()
        ->and($free($petra))->toBeFalse()
        ->and(ScheduleException::query()->where('reason', 'Edukacija')->get()->every(fn ($e) => $e->date_until->format('Y-m-d') === '2027-03-12'))->toBeTrue();
});

it('creates extra hours for several people, and keeps one person per exception when editing', function () {
    Livewire::test(CreateScheduleException::class)
        ->fillForm([
            'type' => ExceptionType::ExtraOpen->value,
            'reason' => 'Subota',
            'date_from' => '2027-03-06',
            'time_from' => '08:00',
            'time_until' => '12:00',
            'user_ids' => [$this->marica->id, $this->ivica->id],
            'location_id' => $this->siget->id,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $created = ScheduleException::query()->where('reason', 'Subota')->get();
    expect($created)->toHaveCount(2)
        ->and($created->pluck('type')->unique()->all())->toBe([ExceptionType::ExtraOpen]);

    // One person picked: back to the edit page of that one exception.
    Livewire::test(CreateScheduleException::class)
        ->fillForm(['type' => ExceptionType::Closed->value, 'reason' => 'Bolovanje', 'date_from' => '2027-04-01', 'user_ids' => [$this->ivica->id]])
        ->call('create')
        ->assertHasNoFormErrors()
        ->assertRedirect(ScheduleExceptionResource::getUrl('edit', ['record' => ScheduleException::query()->where('reason', 'Bolovanje')->sole()]));

    Livewire::test(EditScheduleException::class, ['record' => $created->first()->id])
        ->assertFormFieldExists('user_id')
        ->assertFormFieldHidden('user_ids')
        ->assertSchemaStateSet(['user_id' => $created->first()->user_id]);
});

it('saves the closure, keeps the appointments and offers "Riješi termine"', function () {
    Livewire::test(CreateScheduleException::class)
        ->fillForm([
            'type' => ExceptionType::Closed->value,
            'reason' => 'Bolovanje',
            'date_from' => '2027-03-01',
            'user_ids' => [$this->marica->id],
        ])
        ->call('create')
        ->assertHasNoFormErrors()
        ->assertNotified('U zatvorenom vremenu ima termina: 3');

    expect($this->morning->fresh()->status)->toBe(AppointmentStatus::Booked);

    $exception = ScheduleException::firstWhere('reason', 'Bolovanje');

    Livewire::test(EditScheduleException::class, ['record' => $exception->id])
        ->assertActionVisible('resolveConflicts')
        ->assertActionHasLabel('resolveConflicts', 'Riješi termine (3)')
        ->assertActionHasUrl('resolveConflicts', EditScheduleException::resolveConflictsUrl($exception));
});

it('lists exactly those appointments and cancels them in bulk with a mail', function () {
    $exception = ScheduleException::factory()->create([
        'type' => ExceptionType::Closed, 'reason' => 'Bolovanje',
        'date_from' => '2027-03-01', 'date_until' => '2027-03-01', 'time_from' => null, 'time_until' => null,
        'user_id' => $this->marica->id, 'location_id' => null,
    ]);

    $list = Livewire::test(ListAppointments::class)
        ->filterTable('closure', ['exception' => $exception->id])
        ->assertCanSeeTableRecords([$this->morning, $this->afternoon, $this->pending])
        ->assertCanNotSeeTableRecords([$this->nextDay, $this->otherStaff, $this->cancelled]);

    $list->selectTableRecords([$this->morning->id, $this->afternoon->id, $this->pending->id])
        ->callAction(TestAction::make('bulkCancel')->table()->bulk(), data: ['reason' => 'Bolest djelatnika', 'notify_patient' => true])
        ->assertNotified('Otkazano: 3');

    expect($this->morning->fresh()->status)->toBe(AppointmentStatus::Cancelled)
        ->and($this->morning->fresh()->cancellation_reason)->toBe('Bolest djelatnika')
        ->and(MailLog::query()->where('event', MailEvent::CancelledByClinic->value)->count())->toBe(3)
        ->and(app(ClosureConflicts::class)->forException($exception))->toBeEmpty();
});
