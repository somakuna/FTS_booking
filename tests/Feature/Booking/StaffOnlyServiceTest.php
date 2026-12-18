<?php

use App\Actions\Appointments\CreateAppointment;
use App\Enums\AppointmentSource;
use App\Exceptions\SlotTakenException;
use App\Filament\Resources\Appointments\Pages\BookAppointment;
use App\Filament\Resources\Services\Pages\EditService;
use App\Livewire\Booking\BookingWizard;
use App\Models\Appointment;
use App\Models\Location;
use App\Models\Patient;
use App\Models\Service;
use App\Models\User;
use App\Models\WorkSchedule;
use App\Services\Availability\AvailabilityService;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

/*
 * Service bookable only by staff: active, but not on the public page
 * (user request 18.12.2026., docs/04-dostupnost.md → Prekidači).
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-02-22 08:00', 'Europe/Zagreb'));

    $this->centar = Location::factory()->create(['name' => 'Centar']);
    $this->siget = Location::factory()->create(['name' => 'Siget']);
    $this->open = Service::factory()->create(['name' => 'Prvi pregled']);
    $this->staffOnly = Service::factory()->staffOnly()->create(['name' => 'Kontrola terapije']);
    $this->inactive = Service::factory()->inactive()->create(['name' => 'Stara usluga']);
    $this->ana = User::factory()->create();

    $this->open->locations()->attach($this->centar);
    $this->staffOnly->locations()->attach([$this->centar->id, $this->siget->id]);
    $this->inactive->locations()->attach($this->centar);

    foreach ([$this->open, $this->staffOnly, $this->inactive] as $service) {
        $service->users()->attach($this->ana);
    }

    foreach ([$this->centar, $this->siget] as $location) {
        WorkSchedule::factory()->create(['user_id' => $this->ana->id, 'location_id' => $location->id, 'weekday' => 1, 'starts_at' => '08:00', 'ends_at' => '12:00']);
    }

    $this->patient = Patient::factory()->create();
    $this->monday = CarbonImmutable::parse('2027-03-01 09:00', 'Europe/Zagreb');
});

it('is not offered on the public page, nor is a location that has only such services', function () {
    Livewire::test(BookingWizard::class)
        ->assertSee('Centar')
        ->assertDontSee('Siget')
        ->call('chooseLocation', $this->centar->id)
        ->assertSee('Prvi pregled')
        ->assertDontSee('Kontrola terapije')
        ->assertDontSee('Stara usluga')
        ->call('chooseService', $this->staffOnly->id)
        ->assertNotFound();
});

it('has no online slots and cannot be booked online, even by a forged request', function () {
    $availability = app(AvailabilityService::class);

    expect($availability->slots($this->staffOnly, $this->centar, $this->monday, $this->monday, public: true))->toBeEmpty()
        ->and($availability->slots($this->staffOnly, $this->centar, $this->monday, $this->monday, public: false))->not->toBeEmpty()
        ->and($availability->slots($this->open, $this->centar, $this->monday, $this->monday, public: true))->not->toBeEmpty();

    expect(fn () => app(CreateAppointment::class)($this->patient, $this->staffOnly, $this->centar, $this->monday, AppointmentSource::Online))
        ->toThrow(SlotTakenException::class);
});

it('is booked by hand by staff; an inactive one is not', function () {
    $this->actingAs(User::factory()->create());
    $form = [
        'patient_id' => $this->patient->id,
        'location_id' => $this->siget->id,
        'user_id' => $this->ana->id,
        'date' => '2027-03-01',
        'source' => AppointmentSource::Phone->value,
    ];

    Livewire::test(BookAppointment::class)
        ->fillForm([...$form, 'service_id' => $this->staffOnly->id])
        ->fillForm(['slot' => '09:00'])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Appointment::sole()->service_id)->toBe($this->staffOnly->id);

    Livewire::test(BookAppointment::class)
        ->fillForm([...$form, 'location_id' => $this->centar->id, 'service_id' => $this->inactive->id])
        ->call('create')
        ->assertHasFormErrors(['service_id']);
});

it('is switched in the service form, only while the service is active', function () {
    $this->actingAs(User::factory()->create());

    Livewire::test(EditService::class, ['record' => $this->open->getRouteKey()])
        ->assertFormFieldIsEnabled('online_booking_enabled')
        ->fillForm(['online_booking_enabled' => false])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($this->open->fresh()->isStaffOnly())->toBeTrue();

    Livewire::test(EditService::class, ['record' => $this->open->getRouteKey()])
        ->fillForm(['is_active' => false])
        ->assertFormFieldIsDisabled('online_booking_enabled');
});
