<?php

use App\Models\Location;
use App\Models\Service;
use App\Models\User;
use App\Services\Availability\BookingPolicy;
use App\Services\Availability\OnlineBookingGate;
use App\Settings\BookingSettings;
use Carbon\CarbonImmutable;

function bookingSettings(array $values): void
{
    app(BookingSettings::class)->fill($values)->save();
}

describe('BookingPolicy', function () {
    it('uses global settings when the service has no override', function () {
        $policy = BookingPolicy::for(Service::factory()->create());

        expect($policy->slotStep())->toBe(15)
            ->and($policy->minBookingNotice())->toBe(24)
            ->and($policy->minCancelNotice())->toBe(24)
            ->and($policy->maxBookingDays())->toBe(60);
    });

    it('prefers the service override', function () {
        $policy = BookingPolicy::for(Service::factory()->create([
            'slot_step_minutes' => 30,
            'min_booking_notice_hours' => 2,
            'min_cancel_notice_hours' => 0,
            'max_booking_days' => 14,
        ]));

        expect($policy->slotStep())->toBe(30)
            ->and($policy->minBookingNotice())->toBe(2)
            ->and($policy->minCancelNotice())->toBe(0)
            ->and($policy->maxBookingDays())->toBe(14);
    });

    it('computes notice in real hours and the horizon in local days', function () {
        $policy = BookingPolicy::for(Service::factory()->create(['max_booking_days' => 10]));
        $now = CarbonImmutable::parse('2027-03-01 23:30', 'Europe/Zagreb')->utc();

        expect($policy->earliestStart($now)->toIso8601String())->toBe(CarbonImmutable::parse('2027-03-02 23:30', 'Europe/Zagreb')->utc()->toIso8601String())
            ->and($policy->lastBookableDate($now))->toBe('2027-03-11');
    });

    it('allows cancelling only before the cancel notice', function () {
        $policy = BookingPolicy::for(Service::factory()->create());
        $start = CarbonImmutable::parse('2027-03-10 10:00', 'Europe/Zagreb');

        expect($policy->canCancel($start, $start->subHours(24)))->toBeTrue()
            ->and($policy->canCancel($start, $start->subHours(23)))->toBeFalse();
    });
});

describe('OnlineBookingGate', function () {
    beforeEach(function () {
        $this->now = CarbonImmutable::parse('2027-07-10 12:00', 'Europe/Zagreb');
        $this->user = User::factory()->create();
        $this->location = Location::factory()->create();
    });

    it('is open by default on all levels', function () {
        expect(app(OnlineBookingGate::class)->allows($this->user, $this->location, $this->now))->toBeTrue();
    });

    it('closes globally', function () {
        bookingSettings(['online_booking_enabled' => false, 'online_booking_message' => 'Zatvoreno.']);
        $gate = app(OnlineBookingGate::class);

        expect($gate->isGloballyOpen($this->now))->toBeFalse()
            ->and($gate->allows($this->user, $this->location, $this->now))->toBeFalse()
            ->and($gate->globalMessage())->toBe('Zatvoreno.');
    });

    it('closes per location and per user', function () {
        $closedLocation = Location::factory()->create(['online_booking_enabled' => false]);
        $closedUser = User::factory()->onlineBookingDisabled()->create();
        $gate = app(OnlineBookingGate::class);

        expect($gate->allows($this->user, $closedLocation, $this->now))->toBeFalse()
            ->and($gate->allows($closedUser, $this->location, $this->now))->toBeFalse()
            ->and($gate->allows($this->user, $this->location, $this->now))->toBeTrue();
    });

    it('treats inactive users and locations as closed', function () {
        $gate = app(OnlineBookingGate::class);

        expect($gate->isUserOpen(User::factory()->inactive()->create(), $this->now))->toBeFalse()
            ->and($gate->isLocationOpen(Location::factory()->inactive()->create(), $this->now))->toBeFalse();
    });

    it('pauses between the dates inclusive and lifts the pause afterwards', function (string $now, bool $open) {
        $this->user->update(['online_booking_paused_from' => '2027-07-10', 'online_booking_paused_until' => '2027-07-20']);
        bookingSettings(['online_booking_paused_from' => '2027-07-10', 'online_booking_paused_until' => '2027-07-20']);
        $gate = app(OnlineBookingGate::class);
        $at = CarbonImmutable::parse($now, 'Europe/Zagreb');

        expect($gate->isUserOpen($this->user, $at))->toBe($open)
            ->and($gate->isGloballyOpen($at))->toBe($open);
    })->with([
        'day before' => ['2027-07-09 23:59', true],
        'first day' => ['2027-07-10 00:00', false],
        'last day' => ['2027-07-20 23:59', false],
        'day after' => ['2027-07-21 00:00', true],
    ]);

    it('uses the local date for the pause, not UTC', function () {
        $this->location->update(['online_booking_paused_from' => '2027-07-10', 'online_booking_paused_until' => '2027-07-10']);

        // 2027-07-09 22:30 UTC is already 10 July in Zagreb.
        expect(app(OnlineBookingGate::class)->isLocationOpen($this->location, CarbonImmutable::parse('2027-07-09 22:30', 'UTC')))->toBeFalse();
    });
});
