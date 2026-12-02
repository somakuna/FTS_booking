<?php

use App\Enums\Weekday;
use App\Models\Appointment;
use App\Models\Location;
use App\Models\ScheduleException;
use App\Models\Service;
use App\Models\User;
use App\Models\WorkSchedule;
use Carbon\CarbonImmutable;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-02-22 08:00', 'Europe/Zagreb'));

    $this->service = Service::factory()->create(['name' => 'Pregled terapije', 'slug' => 'pregled']);
    $this->location = Location::factory()->create(['name' => 'Centar', 'slug' => 'centar']);
    $this->user = User::factory()->create(['name' => 'Ana Anić']);
    $this->service->locations()->attach($this->location);
    $this->service->users()->attach($this->user);

    WorkSchedule::factory()->create([
        'user_id' => $this->user->id, 'location_id' => $this->location->id,
        'weekday' => Weekday::Monday, 'starts_at' => '08:00', 'ends_at' => '10:00',
    ]);
});

it('explains each step for a working day', function () {
    Appointment::factory()->at('2027-03-01 09:00', $this->service)->create([
        'user_id' => $this->user->id, 'location_id' => $this->location->id,
    ]);
    ScheduleException::factory()->create(['date_from' => '2027-03-01', 'time_from' => '08:00', 'time_until' => '08:30', 'reason' => 'Sastanak']);

    $this->artisan('booking:diagnose --service=pregled --location=centar --date=2027-03-01')
        ->expectsOutputToContain('Kandidati: Ana Anić.')
        ->expectsOutputToContain('raspored na lokaciji "Centar": 08:00–10:00')
        ->expectsOutputToContain('− zatvoreno 08:00–08:30 (Sastanak)')
        ->expectsOutputToContain('− zauzeto 09:00–09:30 (Rezerviran, Centar)')
        ->expectsOutputToContain('slobodno: 08:30–09:00, 09:30–10:00')
        ->expectsOutputToContain('Slobodno (2):')
        ->assertSuccessful();
});

it('points at the switch when only staff can book', function () {
    $this->location->update(['online_booking_enabled' => false]);

    $this->artisan('booking:diagnose --service=pregled --location=centar --date=2027-03-01')
        ->expectsOutputToContain('Lokacija "Centar" nije aktivna ili joj je online naručivanje isključeno/pauzirano.')
        ->expectsOutputToContain('Nema slobodnih termina.')
        ->expectsOutputToContain('Interno ima termina, javno nema')
        ->assertSuccessful();
});

it('explains a holiday', function () {
    ScheduleException::factory()->holiday()->create(['date_from' => '2027-03-01', 'reason' => 'Blagdan X']);

    $this->artisan("booking:diagnose --service={$this->service->id} --location={$this->location->id} --date=2027-03-01 --user={$this->user->email}")
        ->expectsOutputToContain('− zatvoreno cijeli dan (Blagdan X)')
        ->expectsOutputToContain('Nema slobodnih termina.')
        ->assertSuccessful();
});

it('explains the horizon', function () {
    $this->service->update(['max_booking_days' => 3]);

    $this->artisan('booking:diagnose --service=pregled --location=centar --date=2027-03-01')
        ->expectsOutputToContain('najviše 3 dana unaprijed')
        ->assertSuccessful();
});

it('validates options', function () {
    $this->artisan('booking:diagnose --location=centar')->assertExitCode(2);
    $this->artisan('booking:diagnose --service=nema --location=centar')->assertExitCode(2);
    $this->artisan('booking:diagnose --service=pregled --location=centar --date=1.3.2027')->assertExitCode(2);
});
