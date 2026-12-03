<?php

use App\Actions\Appointments\CancelAppointment;
use App\Actions\Appointments\CreateAppointment;
use App\Actions\Appointments\MoveAppointment;
use App\Enums\Actor;
use App\Enums\AppointmentSource;
use App\Enums\AppointmentStatus;
use App\Enums\FieldType;
use App\Exceptions\InvalidStatusTransition;
use App\Exceptions\SlotTakenException;
use App\Models\Appointment;
use App\Models\BookingField;
use App\Models\Location;
use App\Models\Patient;
use App\Models\Service;
use App\Models\User;
use App\Models\WorkSchedule;
use App\Services\Availability\StaffAssigner;
use App\Settings\BookingSettings;
use App\Support\Token;
use Carbon\CarbonImmutable;

const ZG = 'Europe/Zagreb';

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-02-22 08:00', ZG));
    $this->service = Service::factory()->create(['duration_minutes' => 30, 'buffer_after_minutes' => 10]);
    $this->location = Location::factory()->create();
    $this->ana = User::factory()->create();
    $this->ivo = User::factory()->create();
    $this->service->locations()->attach($this->location);
    $this->service->users()->attach([$this->ana->id, $this->ivo->id]);

    foreach ([$this->ana, $this->ivo] as $user) {
        WorkSchedule::factory()->create(['user_id' => $user->id, 'location_id' => $this->location->id, 'starts_at' => '08:00', 'ends_at' => '12:00']);
    }

    $this->patient = Patient::factory()->create();
    $this->admin = User::factory()->create();
});

function at(string $time): CarbonImmutable
{
    return CarbonImmutable::parse("2027-03-01 {$time}", ZG);
}

function book(string $time, AppointmentSource $source = AppointmentSource::Online, ?User $user = null, bool $force = false, array $answers = [])
{
    return app(CreateAppointment::class)(
        patient: test()->patient,
        service: test()->service,
        location: test()->location,
        start: at($time),
        source: $source,
        user: $user,
        createdBy: $source === AppointmentSource::Online ? null : test()->admin,
        force: $force,
        answers: $answers,
    );
}

describe('online booking', function () {
    it('creates a pending appointment with hashed tokens', function () {
        $result = book('09:00');
        $a = $result->appointment->fresh();

        expect($a->status)->toBe(AppointmentStatus::PendingVerification)
            ->and($a->source)->toBe(AppointmentSource::Online)
            ->and($a->created_by)->toBeNull()
            ->and($a->outside_policy)->toBeFalse()
            ->and($a->starts_at->equalTo(at('09:00')))->toBeTrue()
            ->and($a->ends_at->equalTo(at('09:30')))->toBeTrue()
            ->and($a->blocked_until->equalTo(at('09:40')))->toBeTrue()
            ->and($a->verification_expires_at->equalTo(now()->addMinutes(60)))->toBeTrue()
            ->and($a->verification_token_hash)->toBe(Token::hash($result->verificationToken))
            ->and($a->manage_token_hash)->toBe(Token::hash($result->manageToken))
            ->and($a->manage_token_hash)->not->toBe($result->manageToken);
    });

    it('assigns the least busy user', function () {
        Appointment::factory()->at(at('11:00'), $this->service)->create(['user_id' => $this->ana->id, 'location_id' => $this->location->id]);

        expect(book('09:00')->appointment->user_id)->toBe($this->ivo->id);
    });

    it('breaks ties by the week, then by the lowest id', function () {
        expect(book('09:00')->appointment->user_id)->toBe($this->ana->id); // tie → lowest id

        Appointment::factory()->at(CarbonImmutable::parse('2027-03-02 09:00', ZG), $this->service)->create(['user_id' => $this->ivo->id, 'location_id' => $this->location->id]);

        // Day: ana 1, ivo 0 → ivo.
        expect(book('10:00')->appointment->user_id)->toBe($this->ivo->id);
        // Day: 1 each; week: ana 1, ivo 2 → ana.
        expect(book('11:00')->appointment->user_id)->toBe($this->ana->id);
    });

    it('prefers the staff member the patient already visited, if free', function () {
        // Ivo is busier that day, but the patient was at Ivo's before.
        Appointment::factory()->at(at('11:00'), $this->service)->create(['user_id' => $this->ivo->id, 'location_id' => $this->location->id]);
        Appointment::factory()->at(CarbonImmutable::parse('2027-02-01 09:00', ZG), $this->service)
            ->create(['user_id' => $this->ivo->id, 'location_id' => $this->location->id, 'patient_id' => $this->patient->id, 'status' => AppointmentStatus::Completed]);

        expect(book('09:00')->appointment->user_id)->toBe($this->ivo->id);
    });

    it('takes the most recent visit and ignores cancelled or no-show appointments', function () {
        foreach ([['2027-01-10', $this->ana, AppointmentStatus::Completed], ['2027-02-10', $this->ivo, AppointmentStatus::Arrived], ['2027-02-15', $this->ana, AppointmentStatus::Cancelled], ['2027-02-16', $this->ana, AppointmentStatus::NoShow]] as [$day, $user, $status]) {
            Appointment::factory()->at(CarbonImmutable::parse("{$day} 09:00", ZG), $this->service)
                ->create(['user_id' => $user->id, 'location_id' => $this->location->id, 'patient_id' => $this->patient->id, 'status' => $status]);
        }

        expect(app(StaffAssigner::class)->previousStaff($this->patient, [$this->ana->id, $this->ivo->id]))->toBe([$this->ivo->id, $this->ana->id])
            ->and(book('09:00')->appointment->user_id)->toBe($this->ivo->id);
    });

    it('falls back to least busy when the previous staff member is taken', function () {
        Appointment::factory()->at(CarbonImmutable::parse('2027-02-01 09:00', ZG), $this->service)
            ->create(['user_id' => $this->ivo->id, 'location_id' => $this->location->id, 'patient_id' => $this->patient->id, 'status' => AppointmentStatus::Completed]);
        Appointment::factory()->at(at('09:00'), $this->service)->create(['user_id' => $this->ivo->id, 'location_id' => $this->location->id]);

        expect(book('09:00')->appointment->user_id)->toBe($this->ana->id);
    });

    it('ignores the history with the least_busy setting', function () {
        $settings = app(BookingSettings::class);
        $settings->staff_assignment = StaffAssigner::LEAST_BUSY;
        $settings->save();
        Appointment::factory()->at(at('11:00'), $this->service)->create(['user_id' => $this->ivo->id, 'location_id' => $this->location->id]);
        Appointment::factory()->at(CarbonImmutable::parse('2027-02-01 09:00', ZG), $this->service)
            ->create(['user_id' => $this->ivo->id, 'location_id' => $this->location->id, 'patient_id' => $this->patient->id, 'status' => AppointmentStatus::Completed]);

        expect(book('09:00')->appointment->user_id)->toBe($this->ana->id);
    });

    it('prevents double booking of the same slot', function () {
        book('09:00');
        book('09:00'); // second user still free

        expect(fn () => book('09:00'))->toThrow(SlotTakenException::class)
            ->and(Appointment::count())->toBe(2);
    });

    it('re-checks inside the lock when a concurrent booking wins the race', function () {
        $this->service->users()->detach($this->ivo);

        // Simulate another request committing between the slot lookup and the lock.
        app()->instance(StaffAssigner::class, new class extends StaffAssigner
        {
            public function order(array $userIds, CarbonImmutable $start, ?Patient $patient = null): array
            {
                Appointment::factory()->at($start, test()->service)->create(['user_id' => $userIds[0], 'location_id' => test()->location->id]);

                return $userIds;
            }
        });

        expect(fn () => book('09:00'))->toThrow(SlotTakenException::class)
            ->and(Appointment::count())->toBe(1);
    });

    it('falls back to the next user when the first one was taken meanwhile', function () {
        app()->instance(StaffAssigner::class, new class extends StaffAssigner
        {
            public function order(array $userIds, CarbonImmutable $start, ?Patient $patient = null): array
            {
                Appointment::factory()->at($start, test()->service)->create(['user_id' => $userIds[0], 'location_id' => test()->location->id]);

                return $userIds;
            }
        });

        expect(book('09:00')->appointment->user_id)->toBe($this->ivo->id);
    });

    it('enforces the booking rules', function () {
        $this->travelTo(at('08:00')); // 24 h notice

        expect(fn () => book('09:00'))->toThrow(SlotTakenException::class);
    });

    it('stores a snapshot of the booking field answers', function () {
        $meds = BookingField::factory()->create(['label' => 'Lijekovi', 'type' => FieldType::Textarea]);
        $consent = BookingField::factory()->create(['label' => 'Prvi dolazak', 'type' => FieldType::Checkbox]);
        $otherService = BookingField::factory()->create(['label' => 'Samo za drugu uslugu', 'applies_to_all_services' => false]);
        $otherService->services()->attach(Service::factory()->create());
        $inactive = BookingField::factory()->create(['label' => 'Neaktivno', 'is_active' => false]);

        $a = book('09:00', answers: [$meds->id => ' Varfarin ', $consent->id => '1', $otherService->id => 'x', $inactive->id => 'y', 999 => 'z'])->appointment;

        $meds->update(['label' => 'Preimenovano']);

        expect($a->fresh()->custom_fields)->toBe([
            (string) $meds->id => ['label' => 'Lijekovi', 'value' => 'Varfarin'],
            (string) $consent->id => ['label' => 'Prvi dolazak', 'value' => true],
        ]);
    });

    it('updates the patient activity without re-encrypting', function () {
        $this->travelTo(CarbonImmutable::parse('2027-02-23 10:00', ZG));
        book('09:00');

        expect($this->patient->fresh()->last_activity_at->equalTo(now()))->toBeTrue();
    });
});

describe('staff booking', function () {
    it('creates a booked appointment', function () {
        $a = book('09:00', AppointmentSource::Phone, $this->ana)->appointment;

        expect($a->status)->toBe(AppointmentStatus::Booked)
            ->and($a->created_by)->toBe($this->admin->id)
            ->and($a->verification_token_hash)->toBeNull()
            ->and($a->manage_token_hash)->not->toBeNull()
            ->and($a->outside_policy)->toBeFalse();
    });

    it('ignores public rules', function () {
        $this->travelTo(at('08:30'));

        expect(book('09:00', AppointmentSource::InPerson, $this->ana)->appointment->outside_policy)->toBeFalse();
    });

    it('needs force outside the schedule or into a taken slot and flags outside_policy', function () {
        book('09:00', AppointmentSource::Phone, $this->ana);

        expect(fn () => book('09:00', AppointmentSource::Phone, $this->ana))->toThrow(SlotTakenException::class)
            ->and(fn () => book('13:00', AppointmentSource::Phone, $this->ana))->toThrow(SlotTakenException::class);

        expect(book('09:00', AppointmentSource::Phone, $this->ana, force: true)->appointment->outside_policy)->toBeTrue()
            ->and(book('13:00', AppointmentSource::Phone, $this->ana, force: true)->appointment->outside_policy)->toBeTrue();
    });

    it('links a follow-up', function () {
        $first = book('09:00', AppointmentSource::Phone, $this->ana)->appointment;

        $followup = app(CreateAppointment::class)(
            patient: $this->patient, service: $this->service, location: $this->location,
            start: CarbonImmutable::parse('2027-03-08 09:00', ZG), source: AppointmentSource::Phone,
            user: $this->ana, createdBy: $this->admin, followupOf: $first,
        )->appointment;

        expect($followup->followupOf->id)->toBe($first->id)
            ->and($first->followups->pluck('id')->all())->toBe([$followup->id]);
    });
});

describe('moving', function () {
    it('moves to a free slot, ignoring itself', function () {
        $a = book('09:00', AppointmentSource::Phone, $this->ana)->appointment;

        app(MoveAppointment::class)($a, at('09:15'));

        expect($a->fresh()->starts_at->equalTo(at('09:15')))->toBeTrue()
            ->and($a->fresh()->blocked_until->equalTo(at('09:55')))->toBeTrue()
            ->and($a->fresh()->outside_policy)->toBeFalse();
    });

    it('moves to another user', function () {
        $a = book('09:00', AppointmentSource::Phone, $this->ana)->appointment;

        app(MoveAppointment::class)($a, at('10:00'), user: $this->ivo);

        expect($a->fresh()->user_id)->toBe($this->ivo->id);
    });

    it('resets a confirmed appointment to booked', function () {
        $a = book('09:00', AppointmentSource::Phone, $this->ana)->appointment;
        $a->transitionTo(AppointmentStatus::PatientConfirmed);

        app(MoveAppointment::class)($a, at('10:00'));

        expect($a->fresh()->status)->toBe(AppointmentStatus::Booked)
            ->and($a->fresh()->patient_confirmed_at)->toBeNull();
    });

    it('needs force into a taken slot', function () {
        $a = book('09:00', AppointmentSource::Phone, $this->ana)->appointment;
        book('10:00', AppointmentSource::Phone, $this->ana);

        expect(fn () => app(MoveAppointment::class)($a, at('10:00')))->toThrow(SlotTakenException::class);

        app(MoveAppointment::class)($a, at('10:00'), force: true);

        expect($a->fresh()->outside_policy)->toBeTrue();
    });

    it('does not move cancelled or finished appointments', function () {
        $a = book('09:00', AppointmentSource::Phone, $this->ana)->appointment;
        app(CancelAppointment::class)($a, Actor::Clinic);

        expect(fn () => app(MoveAppointment::class)($a, at('10:00')))->toThrow(InvalidStatusTransition::class);
    });
});

describe('cancelling', function () {
    it('frees the slot', function () {
        $this->service->users()->detach($this->ivo);
        $a = book('09:00')->appointment;

        app(CancelAppointment::class)($a, Actor::Clinic, 'Bolest');

        expect($a->fresh()->cancellation_reason)->toBe('Bolest')
            ->and(book('09:00')->appointment->id)->not->toBe($a->id);
    });

    it('ignores a reason from the patient', function () {
        $a = book('09:00', AppointmentSource::Phone, $this->ana)->appointment;

        app(CancelAppointment::class)($a, Actor::Patient, 'tekst pacijenta');

        expect($a->fresh()->cancellation_reason)->toBeNull();
    });

    it('rejects a patient cancel after the deadline', function () {
        $a = book('09:00', AppointmentSource::Phone, $this->ana)->appointment;
        $this->travelTo(at('08:00'));

        expect(fn () => app(CancelAppointment::class)($a, Actor::Patient))->toThrow(InvalidStatusTransition::class);
    });
});
