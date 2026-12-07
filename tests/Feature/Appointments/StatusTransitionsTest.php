<?php

use App\Enums\Actor;
use App\Enums\AppointmentStatus as S;
use App\Enums\CancelledBy;
use App\Events\AppointmentStatusChanged;
use App\Exceptions\InvalidStatusTransition;
use App\Exceptions\SlotTakenException;
use App\Models\Appointment;
use App\Models\Location;
use App\Models\MailLog;
use App\Models\Service;
use App\Models\User;
use App\Models\WorkSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Spatie\Activitylog\Models\Activity;

/** docs/09-statusi.md, the full table. */
const ALLOWED = [
    ['pending_verification', 'booked', 'patient'],
    ['pending_verification', 'booked', 'clinic'], // confirmed by phone (user request 04.12.2026.)
    ['pending_verification', 'expired', 'system'],
    ['pending_verification', 'cancelled', 'clinic'],
    ['booked', 'patient_confirmed', 'patient'],
    ['booked', 'patient_confirmed', 'clinic'],
    ['booked', 'arrived', 'clinic'],
    ['booked', 'completed', 'clinic'],
    ['booked', 'no_show', 'clinic'],
    ['booked', 'cancelled', 'patient'],
    ['booked', 'cancelled', 'clinic'],
    ['patient_confirmed', 'arrived', 'clinic'],
    ['patient_confirmed', 'completed', 'clinic'],
    ['patient_confirmed', 'no_show', 'clinic'],
    ['patient_confirmed', 'cancelled', 'patient'],
    ['patient_confirmed', 'cancelled', 'clinic'],
    ['arrived', 'completed', 'clinic'],
    ['arrived', 'booked', 'clinic'], // "Vrati na …" (user request 06.12.2026.)
    ['no_show', 'arrived', 'clinic'],
    ['no_show', 'completed', 'clinic'],
    ['no_show', 'booked', 'clinic'],
    ['completed', 'booked', 'clinic'], // not "arrived": completed means arrived too
    ['cancelled', 'booked', 'clinic'],
    ['expired', 'booked', 'clinic'],
];

beforeEach(function () {
    // Appointment on Monday 2027-03-01 09:00; "now" is after it unless a test says otherwise.
    $this->travelTo(CarbonImmutable::parse('2027-03-01 12:00', 'Europe/Zagreb'));
    $this->service = Service::factory()->create();
    $this->location = Location::factory()->create();
    $this->user = User::factory()->create();
    $this->service->locations()->attach($this->location);
    $this->service->users()->attach($this->user);
    WorkSchedule::factory()->create(['user_id' => $this->user->id, 'location_id' => $this->location->id, 'starts_at' => '08:00', 'ends_at' => '14:00']);
});

function appointmentIn(S $status, array $attributes = []): Appointment
{
    return Appointment::factory()->at('2027-03-01 09:00', test()->service)->create([
        'status' => $status,
        'user_id' => test()->user->id,
        'location_id' => test()->location->id,
        'verification_expires_at' => $status === S::PendingVerification ? now()->addHour() : null,
        ...$attributes,
    ]);
}

it('allows every transition in the table', function (string $from, string $to, string $actor) {
    $appointment = appointmentIn(S::from($from));

    // Patient cancels need time before the start; a no-show needs time after it.
    $now = CarbonImmutable::parse($to === 'no_show' ? '2027-03-01 12:00' : '2027-02-20 12:00', 'Europe/Zagreb');

    $appointment->transitionTo(S::from($to), Actor::from($actor), ['now' => $now]);

    expect($appointment->fresh()->status)->toBe(S::from($to));
})->with(ALLOWED);

it('rejects every other transition', function () {
    $allowed = collect(ALLOWED)->map(fn ($t) => implode('|', $t))->flip();
    $rejected = 0;

    foreach (S::cases() as $from) {
        foreach (S::cases() as $to) {
            foreach (Actor::cases() as $actor) {
                if ($allowed->has("{$from->value}|{$to->value}|{$actor->value}")) {
                    continue;
                }

                expect($from->canTransitionTo($to, $actor))->toBeFalse("{$from->value} → {$to->value} by {$actor->value}");
                $rejected++;
            }
        }
    }

    $appointment = appointmentIn(S::Booked);
    expect(fn () => $appointment->transitionTo(S::Expired, Actor::System))->toThrow(InvalidStatusTransition::class)
        ->and(fn () => $appointment->transitionTo(S::Arrived, Actor::Patient))->toThrow(InvalidStatusTransition::class)
        ->and($rejected)->toBe(count(S::cases()) ** 2 * count(Actor::cases()) - count(ALLOWED));
});

it('forbids changing the status directly', function () {
    $appointment = appointmentIn(S::Booked);

    expect(fn () => $appointment->update(['status' => S::Completed]))->toThrow(LogicException::class)
        ->and($appointment->fresh()->status)->toBe(S::Booked);
});

it('sets the timestamps of each step', function () {
    $appointment = appointmentIn(S::PendingVerification);

    $appointment->transitionTo(S::Booked, Actor::Patient);
    expect($appointment->verified_at)->not->toBeNull();

    $appointment->transitionTo(S::PatientConfirmed, Actor::Patient);
    expect($appointment->patient_confirmed_at)->not->toBeNull();

    $appointment->transitionTo(S::Completed);
    expect($appointment->arrived_at)->not->toBeNull()
        ->and($appointment->completed_at)->not->toBeNull();

});

describe('"Vrati na …" after a button pressed by mistake (user request 06.12.2026.)', function () {
    it('goes back to "Potvrdio dolazak" when the patient had confirmed, keeping that time', function () {
        $confirmedAt = CarbonImmutable::parse('2027-02-27 18:00', 'Europe/Zagreb');
        $appointment = appointmentIn(S::PatientConfirmed, ['patient_confirmed_at' => $confirmedAt]);
        $appointment->transitionTo(S::Completed);

        $appointment->undoVisitStatus();

        $fresh = $appointment->fresh();
        expect($fresh->status)->toBe(S::PatientConfirmed)
            ->and($fresh->arrived_at)->toBeNull()
            ->and($fresh->completed_at)->toBeNull()
            ->and($fresh->patient_confirmed_at->equalTo($confirmedAt))->toBeTrue();
    });

    it('goes back to "Rezerviran" otherwise, from arrived and no-show too', function (S $status) {
        $appointment = appointmentIn(S::Booked);
        $appointment->transitionTo($status);

        $appointment->undoVisitStatus();

        expect($appointment->fresh()->status)->toBe(S::Booked)
            ->and($appointment->fresh()->arrived_at)->toBeNull();
    })->with([S::Arrived, S::Completed, S::NoShow]);

    it('sends no mail and needs no free slot (the time was kept all along)', function () {
        $appointment = appointmentIn(S::Booked);
        $appointment->transitionTo(S::Completed);
        // The schedule is gone meanwhile: a slot check would fail, the undo needs none.
        WorkSchedule::query()->delete();

        Mail::fake();
        $appointment->undoVisitStatus();

        expect($appointment->fresh()->status)->toBe(S::Booked)
            ->and($appointment->fresh()->outside_policy)->toBeFalse()
            ->and(MailLog::count())->toBe(0);
        Mail::assertNothingQueued();
        Mail::assertNothingSent();
    });

    it('is not offered for "Završen" as "Došao" any more', function () {
        expect(S::Completed->canTransitionTo(S::Arrived))->toBeFalse();
    });
});

it('rejects a no-show before the start', function () {
    $this->travelTo(CarbonImmutable::parse('2027-03-01 08:59', 'Europe/Zagreb'));

    expect(fn () => appointmentIn(S::Booked)->transitionTo(S::NoShow))->toThrow(InvalidStatusTransition::class);

    $this->travelTo(CarbonImmutable::parse('2027-03-01 09:00', 'Europe/Zagreb'));

    expect(appointmentIn(S::Booked, ['starts_at' => CarbonImmutable::parse('2027-03-01 09:00', 'Europe/Zagreb')])->transitionTo(S::NoShow)->status)->toBe(S::NoShow);
});

describe('cancelling', function () {
    beforeEach(function () {
        $this->travelTo(CarbonImmutable::parse('2027-02-27 09:00', 'Europe/Zagreb'));
    });

    it('lets the patient cancel within the deadline', function () {
        $appointment = appointmentIn(S::Booked)->transitionTo(S::Cancelled, Actor::Patient);

        expect($appointment->cancelled_by)->toBe(CancelledBy::Patient)
            ->and($appointment->cancelled_at)->not->toBeNull();
    });

    it('rejects a patient cancel after the deadline', function () {
        $this->travelTo(CarbonImmutable::parse('2027-02-28 09:01', 'Europe/Zagreb')); // < 24 h before

        expect(fn () => appointmentIn(S::Booked)->transitionTo(S::Cancelled, Actor::Patient))->toThrow(InvalidStatusTransition::class);
    });

    it('lets the clinic cancel any time with a reason', function () {
        $this->travelTo(CarbonImmutable::parse('2027-03-01 08:55', 'Europe/Zagreb'));

        $appointment = appointmentIn(S::Booked)->transitionTo(S::Cancelled, Actor::Clinic, ['reason' => 'Bolest']);

        expect($appointment->cancelled_by)->toBe(CancelledBy::Clinic)
            ->and($appointment->cancellation_reason)->toBe('Bolest');
    });

    it('restores a cancelled appointment when the slot is still free', function () {
        $appointment = appointmentIn(S::Booked)->transitionTo(S::Cancelled, Actor::Clinic, ['reason' => 'Greška']);

        $appointment->transitionTo(S::Booked);

        expect($appointment->fresh())
            ->status->toBe(S::Booked)
            ->cancelled_at->toBeNull()
            ->cancelled_by->toBeNull()
            ->cancellation_reason->toBeNull()
            ->outside_policy->toBeFalse();
    });

    it('needs force to restore into a taken slot', function () {
        $appointment = appointmentIn(S::Booked)->transitionTo(S::Cancelled, Actor::Clinic);
        appointmentIn(S::Booked);

        expect(fn () => $appointment->transitionTo(S::Booked))->toThrow(SlotTakenException::class);

        $appointment->refresh()->transitionTo(S::Booked, context: ['force' => true]);

        expect($appointment->fresh()->status)->toBe(S::Booked)
            ->and($appointment->fresh()->outside_policy)->toBeTrue();
    });
});

it('dispatches an event with the context', function () {
    Event::fake([AppointmentStatusChanged::class]);

    appointmentIn(S::Booked)->transitionTo(S::Arrived, Actor::Clinic, ['notify_patient' => false]);

    Event::assertDispatched(AppointmentStatusChanged::class, fn ($e) => $e->from === S::Booked
        && $e->to === S::Arrived
        && $e->actor === Actor::Clinic
        && $e->context['notify_patient'] === false);
});

it('records the status change in the activity log', function () {
    $appointment = appointmentIn(S::Booked)->transitionTo(S::Arrived);

    $log = Activity::query()->forSubject($appointment)->forEvent('updated')->latest('id')->first();

    expect($log->attribute_changes['attributes']['status'])->toBe('arrived')
        ->and($log->attribute_changes['old']['status'])->toBe('booked');
});

it('lists the next statuses for the UI', function () {
    expect(S::Booked->nextFor())->toBe([S::PatientConfirmed, S::Arrived, S::Completed, S::NoShow, S::Cancelled])
        ->and(S::Expired->nextFor())->toBe([S::Booked])
        ->and(S::Booked->nextFor(Actor::Patient))->toBe([S::PatientConfirmed, S::Cancelled]);
});
