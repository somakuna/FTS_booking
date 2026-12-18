<?php

use App\Actions\Appointments\ChangeAppointmentEnd;
use App\Actions\Appointments\CreateAppointment;
use App\Actions\Appointments\MoveAppointment;
use App\Enums\Actor;
use App\Enums\AppointmentSource;
use App\Enums\AppointmentStatus;
use App\Exceptions\InvalidStatusTransition;
use App\Exceptions\SlotTakenException;
use App\Models\Appointment;
use App\Models\Location;
use App\Models\Patient;
use App\Models\Service;
use App\Models\User;
use App\Models\WorkSchedule;
use App\Services\Availability\AvailabilityService;
use App\Services\Mail\TemplateRenderer;
use Carbon\CarbonImmutable;

/*
 * Length set by hand (user request 17.12.2026.): "Prvo savjetovanje" is
 * 90 minutes by default; when it is expected to take 40, the rest is free.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-02-22 08:00', 'Europe/Zagreb'));
    $this->location = Location::factory()->create();
    $this->long = Service::factory()->create(['name' => 'Prvo savjetovanje', 'duration_minutes' => 90, 'buffer_after_minutes' => 5]);
    $this->short = Service::factory()->create(['duration_minutes' => 30]);
    $this->ana = User::factory()->create();

    foreach ([$this->long, $this->short] as $service) {
        $service->locations()->attach($this->location);
        $service->users()->attach($this->ana);
    }

    // Monday 01.03.2027., 08:00–12:00
    WorkSchedule::factory()->create(['user_id' => $this->ana->id, 'location_id' => $this->location->id, 'starts_at' => '08:00', 'ends_at' => '12:00']);
    $this->patient = Patient::factory()->create();
});

function zg(string $time): CarbonImmutable
{
    return CarbonImmutable::parse("2027-03-01 {$time}", 'Europe/Zagreb');
}

function bookLong(string $time = '09:00', ?int $duration = null): Appointment
{
    return app(CreateAppointment::class)(
        patient: test()->patient, service: test()->long, location: test()->location,
        start: zg($time), source: AppointmentSource::Phone, user: test()->ana, durationMinutes: $duration,
    )->appointment;
}

function freeFor(string $from, string $until): bool
{
    return app(AvailabilityService::class)->freeIntervals(test()->ana, test()->location, '2027-03-01')
        ->fits(zg($from)->getTimestamp(), zg($until)->getTimestamp());
}

it('frees the rest of a confirmed 90-minute consultation shortened to 40 minutes, keeping its status', function () {
    $a = bookLong();
    $a->transitionTo(AppointmentStatus::PatientConfirmed);

    expect(freeFor('09:45', '10:15'))->toBeFalse();

    app(ChangeAppointmentEnd::class)($a, zg('09:40'));
    $a->refresh();

    expect($a->status)->toBe(AppointmentStatus::PatientConfirmed)
        ->and($a->durationMinutes())->toBe(40)
        ->and($a->ends_at->setTimezone('Europe/Zagreb')->format('H:i'))->toBe('09:40')
        ->and($a->blocked_until->setTimezone('Europe/Zagreb')->format('H:i'))->toBe('09:45') // + pause after
        ->and($a->outside_policy)->toBeFalse()
        ->and(freeFor('09:45', '10:30'))->toBeTrue()
        ->and(app(AvailabilityService::class)->isSlotFree($this->ana, $this->location, $this->short, zg('09:45'), enforcePolicy: false))->toBeTrue();
});

it('needs the checkbox only to make it longer over something taken, and marks it outside the rules', function () {
    $a = bookLong('09:00', 40);
    app(CreateAppointment::class)(patient: $this->patient, service: $this->short, location: $this->location, start: zg('10:00'), source: AppointmentSource::Phone, user: $this->ana);

    expect(fn () => app(ChangeAppointmentEnd::class)($a, zg('10:15')))->toThrow(SlotTakenException::class)
        ->and($a->fresh()->durationMinutes())->toBe(40);

    app(ChangeAppointmentEnd::class)($a, zg('09:55')); // longer, still free
    expect($a->fresh()->outside_policy)->toBeFalse();

    app(ChangeAppointmentEnd::class)($a, zg('10:15'), force: true);
    expect($a->fresh()->outside_policy)->toBeTrue();

    // Past the working day: shortening never asks.
    $late = app(CreateAppointment::class)(patient: $this->patient, service: $this->long, location: $this->location, start: zg('11:30'), source: AppointmentSource::Phone, user: $this->ana, force: true)->appointment;
    app(ChangeAppointmentEnd::class)($late, zg('12:30'));
    expect($late->fresh()->durationMinutes())->toBe(60);
});

it('rejects an end before the start or on the next day, and appointments that no longer hold time', function () {
    $a = bookLong();

    expect(fn () => app(ChangeAppointmentEnd::class)($a, zg('09:00')))->toThrow(InvalidArgumentException::class)
        ->and(fn () => app(ChangeAppointmentEnd::class)($a, zg('08:30')))->toThrow(InvalidArgumentException::class)
        ->and(fn () => app(ChangeAppointmentEnd::class)($a, zg('09:00')->addDay()))->toThrow(InvalidArgumentException::class);

    $a->transitionTo(AppointmentStatus::Cancelled, Actor::Clinic);

    expect(fn () => app(ChangeAppointmentEnd::class)($a, zg('09:40')))->toThrow(InvalidStatusTransition::class);
});

it('books a shorter length by hand into a gap too small for the service, but never online', function () {
    app(CreateAppointment::class)(patient: $this->patient, service: $this->short, location: $this->location, start: zg('10:00'), source: AppointmentSource::Phone, user: $this->ana);

    $slots = fn (?int $duration) => app(AvailabilityService::class)
        ->slots($this->long, $this->location, '2027-03-01', '2027-03-01', $this->ana, public: false, durationMinutes: $duration)
        ->map(fn ($slot) => $slot->start->format('H:i'))->all();

    expect($slots(null))->not->toContain('09:00')
        ->and($slots(40))->toContain('09:00');

    expect(fn () => bookLong('09:00'))->toThrow(SlotTakenException::class);
    $a = bookLong('09:00', 40);

    expect($a->durationMinutes())->toBe(40)
        ->and($a->outside_policy)->toBeFalse();

    // Online always 90 (+ 5 pause): 10:30 would fit 40 minutes, not 90 before 12:00.
    expect(fn () => app(CreateAppointment::class)(patient: $this->patient, service: $this->long, location: $this->location, start: zg('10:30'), source: AppointmentSource::Online, user: $this->ana, durationMinutes: 40))
        ->toThrow(SlotTakenException::class);
});

it('keeps a length set by hand when the appointment is moved or restored, and tells it in mails', function () {
    $a = bookLong('09:00', 40);

    app(MoveAppointment::class)($a, zg('10:00'));
    $a->refresh();

    expect($a->durationMinutes())->toBe(40)
        ->and($a->ends_at->setTimezone('Europe/Zagreb')->format('H:i'))->toBe('10:40');

    // Restoring checks 40 minutes, not 90: 10:40–11:30 is taken by now.
    $a->transitionTo(AppointmentStatus::Cancelled, Actor::Clinic);
    app(CreateAppointment::class)(patient: $this->patient, service: $this->short, location: $this->location, start: zg('10:45'), source: AppointmentSource::Phone, user: $this->ana);
    $a->transitionTo(AppointmentStatus::Booked);

    expect($a->fresh()->outside_policy)->toBeFalse()
        ->and(app(TemplateRenderer::class)->variablesFor($a->fresh())['trajanje'])->toBe('40 min');
});
