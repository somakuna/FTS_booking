<?php

use App\Casts\LocalTime;
use App\Enums\ExceptionSource;
use App\Enums\ExceptionType;
use App\Enums\Weekday;
use App\Models\Location;
use App\Models\ScheduleException;
use App\Models\Service;
use App\Models\User;
use App\Models\WorkSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

it('generates slugs for locations and services', function () {
    $location = Location::factory()->create(['name' => 'Zagreb — Črnomerec']);
    $service = Service::factory()->create(['name' => 'Pregled terapije', 'slug' => null]);

    expect($location->slug)->toBe('zagreb-crnomerec')
        ->and($service->slug)->toBe('pregled-terapije');
});

it('links services to users and locations', function () {
    $service = Service::factory()->create();
    $user = User::factory()->create();
    $location = Location::factory()->create();

    $service->users()->attach($user);
    $service->locations()->attach($location);

    expect($user->services->pluck('id')->all())->toBe([$service->id])
        ->and($location->services->pluck('id')->all())->toBe([$service->id]);
});

it('soft deletes users, locations and services', function () {
    $user = User::factory()->create();
    $location = Location::factory()->create();
    $service = Service::factory()->create();

    $user->delete();
    $location->delete();
    $service->delete();

    expect(User::withTrashed()->find($user->id)->trashed())->toBeTrue()
        ->and(Location::withTrashed()->find($location->id)->trashed())->toBeTrue()
        ->and(Service::withTrashed()->find($service->id)->trashed())->toBeTrue();
});

it('denies the panel to a soft-deleted user', function () {
    $user = User::factory()->create();
    $user->delete();

    expect($user->canAccessPanel(Filament\Facades\Filament::getPanel('admin')))->toBeFalse();
});

it('stores online booking pause dates as plain dates', function () {
    $user = User::factory()->create([
        'online_booking_paused_from' => '2027-07-01',
        'online_booking_paused_until' => CarbonImmutable::parse('2027-07-15 13:00'),
    ]);

    expect(DB::table('users')->where('id', $user->id)->value('online_booking_paused_until'))->toBe('2027-07-15')
        ->and($user->fresh()->online_booking_paused_from)->toBeInstanceOf(CarbonImmutable::class)
        ->and($user->fresh()->online_booking_paused_from->format('Y-m-d'))->toBe('2027-07-01')
        ->and($user->fresh()->online_booking_paused_from->timezoneName)->toBe('Europe/Zagreb');
});

it('normalizes local times', function (string $input, string $expected) {
    expect(LocalTime::normalize($input))->toBe($expected);
})->with([
    ['8:00', '08:00:00'],
    ['08:30', '08:30:00'],
    ['14:15:00', '14:15:00'],
    ['24:00', '24:00:00'],
]);

it('rejects invalid times', function () {
    LocalTime::normalize('8h');
})->throws(InvalidArgumentException::class);

describe('work schedule overlap', function () {
    beforeEach(function () {
        $this->user = User::factory()->create();
        $this->existing = WorkSchedule::factory()->create([
            'user_id' => $this->user->id,
            'weekday' => Weekday::Monday,
            'starts_at' => '08:00',
            'ends_at' => '12:00',
            'valid_from' => '2027-01-01',
            'valid_until' => '2027-06-30',
        ]);
    });

    it('detects an overlap on another location', function () {
        expect(WorkSchedule::findOverlap($this->user->id, Weekday::Monday, '11:00', '15:00', '2027-03-01', null)?->id)
            ->toBe($this->existing->id);
    });

    it('allows adjacent intervals', function () {
        expect(WorkSchedule::findOverlap($this->user->id, Weekday::Monday, '12:00', '16:00'))->toBeNull()
            ->and(WorkSchedule::findOverlap($this->user->id, Weekday::Monday, '06:00', '08:00'))->toBeNull();
    });

    it('ignores other weekdays and other users', function () {
        expect(WorkSchedule::findOverlap($this->user->id, Weekday::Tuesday, '08:00', '12:00'))->toBeNull()
            ->and(WorkSchedule::findOverlap(User::factory()->create()->id, Weekday::Monday, '08:00', '12:00'))->toBeNull();
    });

    it('ignores non-overlapping validity periods', function () {
        expect(WorkSchedule::findOverlap($this->user->id, Weekday::Monday, '08:00', '12:00', '2027-07-01', null))->toBeNull()
            ->and(WorkSchedule::findOverlap($this->user->id, Weekday::Monday, '08:00', '12:00', null, '2026-12-31'))->toBeNull();
    });

    it('treats open validity bounds as unlimited', function () {
        expect(WorkSchedule::findOverlap($this->user->id, Weekday::Monday, '09:00', '10:00'))->not->toBeNull()
            ->and(WorkSchedule::findOverlap($this->user->id, Weekday::Monday, '09:00', '10:00', null, '2027-01-01'))->not->toBeNull()
            ->and(WorkSchedule::findOverlap($this->user->id, Weekday::Monday, '09:00', '10:00', '2027-06-30', null))->not->toBeNull();
    });

    it('ignores the row being edited', function () {
        expect(WorkSchedule::findOverlap($this->user->id, Weekday::Monday, '08:00', '13:00', ignoreId: $this->existing->id))->toBeNull();
    });
});

it('finds work schedules valid on a date', function () {
    $always = WorkSchedule::factory()->create();
    $limited = WorkSchedule::factory()->create(['valid_from' => '2027-01-01', 'valid_until' => '2027-01-31']);

    expect(WorkSchedule::validOn('2027-01-15')->pluck('id')->sort()->values()->all())->toBe([$always->id, $limited->id])
        ->and(WorkSchedule::validOn('2027-02-01')->pluck('id')->all())->toBe([$always->id]);
});

describe('schedule exceptions', function () {
    it('defaults to a single manual day and records the creator', function () {
        $this->actingAs($author = User::factory()->create());

        $exception = ScheduleException::create([
            'type' => ExceptionType::Closed,
            'date_from' => '2027-08-05',
            'reason' => 'Godišnji',
        ]);

        expect($exception->date_until->format('Y-m-d'))->toBe('2027-08-05')
            ->and($exception->source)->toBe(ExceptionSource::Manual)
            ->and($exception->created_by)->toBe($author->id)
            ->and($exception->isWholeDay())->toBeTrue();
    });

    it('requires user, location and times for extra opening hours', function () {
        ScheduleException::factory()->create(['type' => ExceptionType::ExtraOpen]);
    })->throws(InvalidArgumentException::class);

    it('accepts complete extra opening hours', function () {
        expect(ScheduleException::factory()->extraOpen()->create()->exists)->toBeTrue();
    });

    it('rejects an end date before the start date', function () {
        ScheduleException::factory()->create(['date_from' => '2027-08-05', 'date_until' => '2027-08-04']);
    })->throws(InvalidArgumentException::class);

    it('rejects a single time or an inverted time range', function (array $times) {
        ScheduleException::factory()->create($times);
    })->with([
        [['time_from' => '10:00']],
        [['time_from' => '12:00', 'time_until' => '10:00']],
    ])->throws(InvalidArgumentException::class);

    it('finds exceptions covering a date and applying to a user and location', function () {
        $user = User::factory()->create();
        $location = Location::factory()->create();

        $everyone = ScheduleException::factory()->create(['date_from' => '2027-12-24', 'date_until' => '2027-12-26']);
        $mine = ScheduleException::factory()->create(['user_id' => $user->id, 'date_from' => '2027-12-25', 'date_until' => '2027-12-25']);
        $otherLocation = ScheduleException::factory()->create(['location_id' => Location::factory(), 'date_from' => '2027-12-25', 'date_until' => '2027-12-25']);
        ScheduleException::factory()->create(['date_from' => '2027-12-27', 'date_until' => '2027-12-27']);

        $ids = ScheduleException::covering('2027-12-25')->appliesTo($user->id, $location->id)->pluck('id')->sort()->values()->all();

        expect($ids)->toBe([$everyone->id, $mine->id])
            ->and($ids)->not->toContain($otherLocation->id);
    });
});
