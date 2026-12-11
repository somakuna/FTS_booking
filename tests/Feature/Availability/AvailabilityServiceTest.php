<?php

use App\Actions\Appointments\CreateAppointment;
use App\Enums\AppointmentSource;
use App\Enums\AppointmentStatus;
use App\Enums\ExceptionType;
use App\Enums\Weekday;
use App\Exceptions\SlotTakenException;
use App\Models\Appointment;
use App\Models\Location;
use App\Models\Patient;
use App\Models\ScheduleException;
use App\Models\Service;
use App\Models\User;
use App\Models\WorkSchedule;
use App\Services\Availability\AvailabilityService;
use App\Services\Availability\Slot;
use App\Settings\BookingSettings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

const TZ = 'Europe/Zagreb';

/**
 * Monday 2027-03-01; "now" is a week earlier so notice/horizon don't interfere.
 */
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-02-22 08:00', TZ));

    $this->service = Service::factory()->create(['duration_minutes' => 30]);
    $this->location = Location::factory()->create();
    $this->user = User::factory()->create();

    $this->service->locations()->attach($this->location);
    $this->service->users()->attach($this->user);

    WorkSchedule::factory()->create([
        'user_id' => $this->user->id,
        'location_id' => $this->location->id,
        'weekday' => Weekday::Monday,
        'starts_at' => '08:00',
        'ends_at' => '12:00',
    ]);
});

function availability(): AvailabilityService
{
    return app(AvailabilityService::class);
}

/**
 * @param  Collection<int, Slot>  $slots
 * @return list<string> local "H:i"
 */
function times(Collection $slots): array
{
    return $slots->map(fn (Slot $s) => $s->start->format('H:i'))->all();
}

function slotsOn(string $date, bool $public = true, ?Service $service = null, ?Location $location = null, ?User $user = null): Collection
{
    return availability()->slots(
        $service ?? test()->service,
        $location ?? test()->location,
        $date,
        $date,
        user: $user,
        public: $public,
    );
}

function settings(array $values): void
{
    app(BookingSettings::class)->fill($values)->save();
}

describe('basic schedule', function () {
    it('returns slots on the 15-minute grid', function () {
        expect(times(slotsOn('2027-03-01')))->toBe([
            '08:00', '08:15', '08:30', '08:45', '09:00', '09:15', '09:30', '09:45',
            '10:00', '10:15', '10:30', '10:45', '11:00', '11:15', '11:30',
        ]);
    });

    it('uses the 30-minute grid aligned from midnight', function () {
        $this->service->update(['slot_step_minutes' => 30]);
        WorkSchedule::first()->update(['starts_at' => '08:10']);

        // 08:10 is not on the grid: first start is 08:30.
        expect(times(slotsOn('2027-03-01')))->toBe(['08:30', '09:00', '09:30', '10:00', '10:30', '11:00', '11:30']);
    });

    it('has no slots on days without a schedule', function () {
        expect(slotsOn('2027-03-02'))->toBeEmpty();
    });

    it('returns slots in the booking timezone with the free user ids', function () {
        $slot = slotsOn('2027-03-01')->first();

        expect($slot->start->timezoneName)->toBe(TZ)
            ->and($slot->start->utc()->format('H:i'))->toBe('07:00')
            ->and($slot->userIds)->toBe([$this->user->id]);
    });

    it('lists every free user for a shared slot', function () {
        $second = User::factory()->create();
        $this->service->users()->attach($second);
        WorkSchedule::factory()->create([
            'user_id' => $second->id, 'location_id' => $this->location->id,
            'weekday' => Weekday::Monday, 'starts_at' => '11:00', 'ends_at' => '13:00',
        ]);

        $slots = slotsOn('2027-03-01')->keyBy(fn (Slot $s) => $s->start->format('H:i'));

        expect($slots['08:00']->userIds)->toBe([$this->user->id])
            ->and($slots['11:00']->userIds)->toBe([$this->user->id, $second->id])
            ->and($slots['12:30']->userIds)->toBe([$second->id]);
    });

    it('spans a multi-day range', function () {
        $dates = availability()->slots($this->service, $this->location, '2027-03-01', '2027-03-14')
            ->map(fn (Slot $s) => $s->start->toDateString())->unique()->values()->all();

        expect($dates)->toBe(['2027-03-01', '2027-03-08']);
    });
});

it('fits the buffers inside free time', function () {
    $this->service->update(['buffer_before_minutes' => 15, 'buffer_after_minutes' => 15]);

    $times = times(slotsOn('2027-03-01'));

    expect($times[0])->toBe('08:15')
        ->and(end($times))->toBe('11:15')
        ->and($times)->toHaveCount(13);
});

it('rejects services longer than the free interval', function () {
    $this->service->update(['duration_minutes' => 300]);

    expect(slotsOn('2027-03-01'))->toBeEmpty();
});

describe('two locations on the same day', function () {
    beforeEach(function () {
        $this->other = Location::factory()->create();
        $this->service->locations()->attach($this->other);
        WorkSchedule::factory()->create([
            'user_id' => $this->user->id, 'location_id' => $this->other->id,
            'weekday' => Weekday::Monday, 'starts_at' => '13:00', 'ends_at' => '15:00',
        ]);
    });

    it('offers slots only at the location of the schedule', function () {
        expect(times(slotsOn('2027-03-01'))[0])->toBe('08:00')
            ->and(times(slotsOn('2027-03-01', location: $this->other))[0])->toBe('13:00')
            ->and(times(slotsOn('2027-03-01', location: $this->other)))->not->toContain('09:00');
    });

    it('blocks the user on location B with an appointment on location A', function () {
        Appointment::factory()->at('2027-03-01 13:00', $this->service)->create([
            'user_id' => $this->user->id,
            'location_id' => $this->location->id,
            'outside_policy' => true,
        ]);

        expect(times(slotsOn('2027-03-01', location: $this->other)))->toBe(['13:30', '13:45', '14:00', '14:15', '14:30']);
    });
});

describe('exceptions', function () {
    it('closes everything on a holiday', function () {
        ScheduleException::factory()->holiday()->create(['date_from' => '2027-03-01', 'date_until' => '2027-03-01']);

        expect(slotsOn('2027-03-01'))->toBeEmpty();
    });

    it('closes a location for everyone, but not other locations', function () {
        ScheduleException::factory()->create(['location_id' => $this->location->id, 'date_from' => '2027-03-01']);
        $closedElsewhere = Location::factory()->create();
        ScheduleException::factory()->create(['location_id' => $closedElsewhere->id, 'date_from' => '2027-03-08']);

        expect(slotsOn('2027-03-01'))->toBeEmpty()
            ->and(slotsOn('2027-03-08'))->not->toBeEmpty();
    });

    it('closes a user on leave over several days', function () {
        ScheduleException::factory()->create(['user_id' => $this->user->id, 'date_from' => '2027-02-27', 'date_until' => '2027-03-05']);
        ScheduleException::factory()->create(['user_id' => User::factory()->create()->id, 'date_from' => '2027-03-08']);

        expect(slotsOn('2027-03-01'))->toBeEmpty()
            ->and(slotsOn('2027-03-08'))->not->toBeEmpty();
    });

    it('removes part of a day', function () {
        ScheduleException::factory()->create(['date_from' => '2027-03-01', 'time_from' => '09:00', 'time_until' => '11:00']);

        expect(times(slotsOn('2027-03-01')))->toBe(['08:00', '08:15', '08:30', '11:00', '11:15', '11:30']);
    });

    it('opens extra hours on a Saturday', function () {
        ScheduleException::factory()->create([
            'type' => ExceptionType::ExtraOpen,
            'user_id' => $this->user->id,
            'location_id' => $this->location->id,
            'date_from' => '2027-03-06',
            'time_from' => '09:00',
            'time_until' => '10:00',
            'reason' => 'Subota',
        ]);

        expect(times(slotsOn('2027-03-06')))->toBe(['09:00', '09:15', '09:30']);
    });

    it('lets a closure win over extra hours on the same day', function () {
        ScheduleException::factory()->create([
            'type' => ExceptionType::ExtraOpen, 'user_id' => $this->user->id, 'location_id' => $this->location->id,
            'date_from' => '2027-03-06', 'time_from' => '09:00', 'time_until' => '10:00', 'reason' => 'Subota',
        ]);
        ScheduleException::factory()->holiday()->create(['date_from' => '2027-03-06']);

        expect(slotsOn('2027-03-06'))->toBeEmpty();
    });

    it('ignores soft-deleted exceptions', function () {
        ScheduleException::factory()->holiday()->create(['date_from' => '2027-03-01'])->delete();

        expect(slotsOn('2027-03-01'))->not->toBeEmpty();
    });
});

it('respects the schedule validity period', function () {
    WorkSchedule::first()->update(['valid_from' => '2027-03-02', 'valid_until' => '2027-03-31']);

    expect(slotsOn('2027-03-01'))->toBeEmpty()
        ->and(slotsOn('2027-03-08'))->not->toBeEmpty();

    WorkSchedule::first()->update(['valid_from' => null, 'valid_until' => '2027-03-07']);

    expect(slotsOn('2027-03-01'))->not->toBeEmpty()
        ->and(slotsOn('2027-03-08'))->toBeEmpty();
});

describe('booking rules', function () {
    it('applies the minimum notice to public booking only', function () {
        $this->travelTo(CarbonImmutable::parse('2027-02-28 10:00', TZ)); // 24 h before → 10:00 Monday

        expect(times(slotsOn('2027-03-01'))[0])->toBe('10:00')
            ->and(times(slotsOn('2027-03-01', public: false))[0])->toBe('08:00');
    });

    it('never offers past times, not even to staff', function () {
        $this->travelTo(CarbonImmutable::parse('2027-03-01 09:05', TZ));

        expect(times(slotsOn('2027-03-01', public: false))[0])->toBe('09:15')
            ->and(slotsOn('2027-02-22', public: false))->toBeEmpty();
    });

    it('applies the horizon to public booking only', function () {
        settings(['max_booking_days' => 5]); // 2027-02-22 + 5 = 2027-02-27

        expect(slotsOn('2027-03-01'))->toBeEmpty()
            ->and(slotsOn('2027-03-01', public: false))->not->toBeEmpty();
    });

    it('uses the service override', function () {
        $this->travelTo(CarbonImmutable::parse('2027-03-01 07:00', TZ));
        expect(slotsOn('2027-03-01'))->toBeEmpty();

        $this->service->update(['min_booking_notice_hours' => 2]);

        expect(times(slotsOn('2027-03-01'))[0])->toBe('09:00');
    });
});

describe('occupancy', function () {
    it('blocks booked, confirmed, arrived, completed and no-show appointments', function (AppointmentStatus $status) {
        Appointment::factory()->at('2027-03-01 09:00', $this->service)->status($status)->create([
            'user_id' => $this->user->id, 'location_id' => $this->location->id,
        ]);

        expect(times(slotsOn('2027-03-01')))->not->toContain('09:00')
            ->and(times(slotsOn('2027-03-01')))->not->toContain('08:45')
            ->and(times(slotsOn('2027-03-01')))->toContain('09:30');
    })->with(AppointmentStatus::alwaysOccupying());

    it('does not block cancelled or expired appointments', function (AppointmentStatus $status) {
        Appointment::factory()->at('2027-03-01 09:00', $this->service)->status($status)->create([
            'user_id' => $this->user->id, 'location_id' => $this->location->id,
        ]);

        expect(times(slotsOn('2027-03-01')))->toContain('09:00');
    })->with([AppointmentStatus::Cancelled, AppointmentStatus::Expired]);

    it('blocks a pending verification only until it expires', function () {
        Appointment::factory()->at('2027-03-01 09:00', $this->service)
            ->pendingUntil(CarbonImmutable::parse('2027-02-22 09:00', TZ))
            ->create(['user_id' => $this->user->id, 'location_id' => $this->location->id]);

        expect(times(slotsOn('2027-03-01')))->not->toContain('09:00');

        $this->travelTo(CarbonImmutable::parse('2027-02-22 09:00:01', TZ));

        expect(times(slotsOn('2027-03-01')))->toContain('09:00');
    });

    it('ignores soft-deleted appointments', function () {
        Appointment::factory()->at('2027-03-01 09:00', $this->service)->create([
            'user_id' => $this->user->id, 'location_id' => $this->location->id,
        ])->delete();

        expect(times(slotsOn('2027-03-01')))->toContain('09:00');
    });

    it('blocks with the buffers of the existing appointment', function () {
        $withBuffers = Service::factory()->create(['duration_minutes' => 30, 'buffer_before_minutes' => 15, 'buffer_after_minutes' => 15]);
        Appointment::factory()->at('2027-03-01 09:00', $withBuffers)->create([
            'user_id' => $this->user->id, 'location_id' => $this->location->id,
        ]);

        // Blocked 08:45–09:45.
        expect(times(slotsOn('2027-03-01')))->toContain('08:15')
            ->not->toContain('08:30')
            ->not->toContain('09:30')
            ->toContain('09:45');
    });
});

function limitAppointment(string $start, array $attributes = []): Appointment
{
    return Appointment::factory()->at($start, test()->service)->create([
        'user_id' => test()->user->id, 'location_id' => test()->location->id, ...$attributes,
    ]);
}

describe('daily limit per staff member (user request 11.12.2026.)', function () {
    beforeEach(function () {
        $this->service->update(['max_per_day' => 2]);
    });

    it('offers nothing that day once the limit is reached, for staff too', function () {
        limitAppointment('2027-03-01 08:00');

        expect(slotsOn('2027-03-01'))->not->toBeEmpty();

        limitAppointment('2027-03-01 10:00');

        expect(slotsOn('2027-03-01'))->toBeEmpty()
            ->and(slotsOn('2027-03-01', public: false))->toBeEmpty()
            ->and(slotsOn('2027-03-08'))->not->toBeEmpty();
    });

    it('counts all locations, but not other services, other staff or cancelled ones', function () {
        $other = Location::factory()->create();
        $otherService = Service::factory()->create(['duration_minutes' => 30]);
        $colleague = User::factory()->create();

        limitAppointment('2027-03-01 08:00', ['location_id' => $other->id]);
        limitAppointment('2027-03-01 09:00', ['status' => AppointmentStatus::Cancelled]);
        limitAppointment('2027-03-01 09:30', ['service_id' => $otherService->id]);
        limitAppointment('2027-03-01 10:00', ['user_id' => $colleague->id]);

        expect(slotsOn('2027-03-01'))->not->toBeEmpty();

        limitAppointment('2027-03-01 11:00');

        expect(slotsOn('2027-03-01'))->toBeEmpty();
    });

    it('is checked again before writing, and a move within the day ignores itself', function () {
        limitAppointment('2027-03-01 08:00');
        $second = limitAppointment('2027-03-01 10:00');
        $start = CarbonImmutable::parse('2027-03-01 11:00', TZ);

        expect(availability()->isSlotFree($this->user, $this->location, $this->service, $start))->toBeFalse()
            ->and(availability()->isSlotFree($this->user, $this->location, $this->service, $start, enforcePolicy: false))->toBeFalse()
            ->and(availability()->isSlotFree($this->user, $this->location, $this->service, $start, ignoreAppointmentId: $second->id))->toBeTrue();
    });

    it('lets staff book over the limit only on purpose, marked outside the rules', function () {
        limitAppointment('2027-03-01 08:00');
        limitAppointment('2027-03-01 10:00');
        $book = fn (bool $force) => app(CreateAppointment::class)(
            patient: Patient::factory()->create(),
            service: $this->service,
            location: $this->location,
            start: CarbonImmutable::parse('2027-03-01 11:00', TZ),
            source: AppointmentSource::Phone,
            user: $this->user,
            force: $force,
        );

        expect(fn () => $book(false))->toThrow(SlotTakenException::class)
            ->and($book(true)->appointment->outside_policy)->toBeTrue();
    });

    it('explains the limit in booking:diagnose', function () {
        limitAppointment('2027-03-01 08:00');
        limitAppointment('2027-03-01 10:00');
        $lines = [];

        availability()->slots($this->service, $this->location, '2027-03-01', '2027-03-01', trace: function (string $line) use (&$lines) {
            $lines[] = $line;
        });

        expect(implode('
', $lines))->toContain('dosegnut dnevni limit usluge')->toContain('(2/2)');
    });
});

describe('daylight saving time', function () {
    it('skips the missing hour in spring', function () {
        // 2027-03-28: clocks jump from 02:00 to 03:00.
        $this->service->update(['slot_step_minutes' => 30]);
        WorkSchedule::factory()->create([
            'user_id' => $this->user->id, 'location_id' => $this->location->id,
            'weekday' => Weekday::Sunday, 'starts_at' => '01:00', 'ends_at' => '05:00',
        ]);

        $slots = slotsOn('2027-03-28');

        expect(times($slots))->toBe(['01:00', '01:30', '03:00', '03:30', '04:00', '04:30'])
            ->and($slots->first()->start->utc()->format('H:i'))->toBe('00:00')  // CET +1
            ->and($slots[2]->start->utc()->format('H:i'))->toBe('01:00');       // CEST +2
    });

    it('maps local times to the right UTC offset around the autumn change', function () {
        // 2027-10-31: clocks go back from 03:00 to 02:00.
        $this->travelTo(CarbonImmutable::parse('2027-10-20 08:00', TZ));
        WorkSchedule::factory()->create([
            'user_id' => $this->user->id, 'location_id' => $this->location->id,
            'weekday' => Weekday::Saturday, 'starts_at' => '08:00', 'ends_at' => '09:00',
        ]);

        $saturday = slotsOn('2027-10-30')->first();
        $monday = slotsOn('2027-11-01')->first();

        expect($saturday->start->format('H:i'))->toBe('08:00')
            ->and($saturday->start->utc()->format('H:i'))->toBe('06:00')
            ->and($monday->start->format('H:i'))->toBe('08:00')
            ->and($monday->start->utc()->format('H:i'))->toBe('07:00');
    });
});

describe('online switches', function () {
    it('closes public booking globally but keeps staff slots', function () {
        settings(['online_booking_enabled' => false]);

        expect(slotsOn('2027-03-01'))->toBeEmpty()
            ->and(slotsOn('2027-03-01', public: false))->not->toBeEmpty();
    });

    it('closes a location', function () {
        $this->location->update(['online_booking_enabled' => false]);

        expect(slotsOn('2027-03-01'))->toBeEmpty()
            ->and(slotsOn('2027-03-01', public: false))->not->toBeEmpty();
    });

    it('closes a user', function () {
        $this->user->update(['online_booking_enabled' => false]);

        expect(slotsOn('2027-03-01'))->toBeEmpty()
            ->and(slotsOn('2027-03-01', public: false))->not->toBeEmpty();
    });

    it('lifts a pause automatically after its last day', function () {
        $this->user->update(['online_booking_paused_from' => '2027-02-20', 'online_booking_paused_until' => '2027-02-23']);

        expect(slotsOn('2027-03-01'))->toBeEmpty();

        $this->travelTo(CarbonImmutable::parse('2027-02-24 00:00', TZ));

        expect(slotsOn('2027-03-01'))->not->toBeEmpty();
    });

    it('excludes inactive users even for staff', function () {
        $this->user->update(['is_active' => false]);

        expect(slotsOn('2027-03-01', public: false))->toBeEmpty();
    });

    it('requires the service to be offered at the location and by the user', function () {
        $this->service->locations()->detach();
        expect(slotsOn('2027-03-01', public: false))->toBeEmpty();

        $this->service->locations()->attach($this->location);
        $this->service->users()->detach();
        expect(slotsOn('2027-03-01', public: false))->toBeEmpty();
    });

    it('hides inactive services publicly', function () {
        $this->service->update(['is_active' => false]);

        expect(slotsOn('2027-03-01'))->toBeEmpty()
            ->and(slotsOn('2027-03-01', public: false))->not->toBeEmpty();
    });
});

describe('isSlotFree', function () {
    it('accepts a free aligned slot', function () {
        expect(availability()->isSlotFree($this->user, $this->location, $this->service, CarbonImmutable::parse('2027-03-01 09:00', TZ)))->toBeTrue();
    });

    it('rejects an off-grid start publicly but accepts it for staff', function () {
        $start = CarbonImmutable::parse('2027-03-01 09:05', TZ);

        expect(availability()->isSlotFree($this->user, $this->location, $this->service, $start))->toBeFalse()
            ->and(availability()->isSlotFree($this->user, $this->location, $this->service, $start, enforcePolicy: false))->toBeTrue();
    });

    it('rejects occupied time and outside the schedule', function () {
        $appointment = Appointment::factory()->at('2027-03-01 09:00', $this->service)->create([
            'user_id' => $this->user->id, 'location_id' => $this->location->id,
        ]);

        expect(availability()->isSlotFree($this->user, $this->location, $this->service, CarbonImmutable::parse('2027-03-01 09:15', TZ), enforcePolicy: false))->toBeFalse()
            ->and(availability()->isSlotFree($this->user, $this->location, $this->service, CarbonImmutable::parse('2027-03-01 11:45', TZ), enforcePolicy: false))->toBeFalse()
            // Moving an appointment ignores itself.
            ->and(availability()->isSlotFree($this->user, $this->location, $this->service, CarbonImmutable::parse('2027-03-01 09:15', TZ), enforcePolicy: false, ignoreAppointmentId: $appointment->id))->toBeTrue();
    });

    it('applies notice and the switch when enforcing policy', function () {
        $start = CarbonImmutable::parse('2027-03-01 09:00', TZ);
        $this->travelTo($start->subHours(2));

        expect(availability()->isSlotFree($this->user, $this->location, $this->service, $start))->toBeFalse()
            ->and(availability()->isSlotFree($this->user, $this->location, $this->service, $start, enforcePolicy: false))->toBeTrue();

        $this->travelBack();
        $this->travelTo(CarbonImmutable::parse('2027-02-22 08:00', TZ));
        $this->user->update(['online_booking_enabled' => false]);

        expect(availability()->isSlotFree($this->user->fresh(), $this->location, $this->service, $start))->toBeFalse();
    });

    it('agrees with slots() for every offered slot', function () {
        Appointment::factory()->at('2027-03-01 10:00', $this->service)->create([
            'user_id' => $this->user->id, 'location_id' => $this->location->id,
        ]);

        foreach (slotsOn('2027-03-01') as $slot) {
            expect(availability()->isSlotFree($this->user, $this->location, $this->service, $slot->start))->toBeTrue();
        }
    });
});

describe('availableDays', function () {
    it('lists bookable days of a month', function () {
        expect(availability()->availableDays($this->service, $this->location, 2027, 3))
            ->toBe(['2027-03-01', '2027-03-08', '2027-03-15', '2027-03-22', '2027-03-29']);
    });

    it('is invalidated when the schedule changes', function () {
        expect(availability()->availableDays($this->service, $this->location, 2027, 3))->toHaveCount(5);

        ScheduleException::factory()->create(['date_from' => '2027-03-08']);

        expect(availability()->availableDays($this->service, $this->location, 2027, 3))->not->toContain('2027-03-08');
    });

    it('is invalidated when settings change', function () {
        expect(availability()->availableDays($this->service, $this->location, 2027, 3))->toHaveCount(5);

        settings(['online_booking_enabled' => false]);

        expect(availability()->availableDays($this->service, $this->location, 2027, 3))->toBe([]);
    });
});

/**
 * @return list<User> $count more users with the same Monday 08:00–12:00
 */
function moreUsers(int $count): array
{
    return collect(range(1, $count))->map(function () {
        $user = User::factory()->create();
        test()->service->users()->attach($user);
        WorkSchedule::factory()->create([
            'user_id' => $user->id,
            'location_id' => test()->location->id,
            'weekday' => Weekday::Monday,
            'starts_at' => '08:00',
            'ends_at' => '12:00',
        ]);

        return $user;
    })->all();
}

describe('several users', function () {
    it('keeps exceptions and appointments of one user away from the others', function () {
        [$onLeave, $busy, $extra] = moreUsers(3);

        ScheduleException::factory()->create(['user_id' => $onLeave->id, 'date_from' => '2027-03-01']);
        Appointment::factory()->at('2027-03-01 09:00', $this->service)->create([
            'user_id' => $busy->id, 'location_id' => $this->location->id,
        ]);
        ScheduleException::factory()->create([
            'type' => ExceptionType::ExtraOpen,
            'user_id' => $extra->id,
            'location_id' => $this->location->id,
            'date_from' => '2027-03-01',
            'time_from' => '13:00',
            'time_until' => '14:00',
        ]);

        $usersAt = fn (string $time) => slotsOn('2027-03-01')
            ->first(fn (Slot $s) => $s->start->format('H:i') === $time)
            ?->userIds ?? [];

        expect($usersAt('08:00'))->toBe([$this->user->id, $busy->id, $extra->id])
            ->and($usersAt('09:00'))->toBe([$this->user->id, $extra->id])
            ->and($usersAt('13:00'))->toBe([$extra->id]);
    });

    it('loads the day with the same number of queries for 1 or 6 users', function () {
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            slotsOn('2027-03-01');
            $queries = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $queries;
        };

        slotsOn('2027-03-01'); // settings are loaded once per request
        $single = $count();
        moreUsers(5);

        expect(slotsOn('2027-03-01')->first()->userIds)->toHaveCount(6)
            ->and($count())->toBe($single);
    });
});
