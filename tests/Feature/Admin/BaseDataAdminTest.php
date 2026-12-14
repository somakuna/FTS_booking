<?php

use App\Enums\ExceptionSource;
use App\Enums\ExceptionType;
use App\Enums\Weekday;
use App\Filament\Forms\TimeSelect;
use App\Filament\Pages\GeneralSettings;
use App\Filament\Resources\Locations\Pages\CreateLocation;
use App\Filament\Resources\ScheduleExceptions\Pages\CreateScheduleException;
use App\Filament\Resources\ScheduleExceptions\Pages\ListScheduleExceptions;
use App\Filament\Resources\Services\Pages\CreateService;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\WorkSchedules\Pages\CreateWorkSchedule;
use App\Filament\Resources\WorkSchedules\Pages\EditWorkSchedule;
use App\Filament\Support\LocationBadge;
use App\Models\Location;
use App\Models\ScheduleException;
use App\Models\Service;
use App\Models\User;
use App\Models\WorkSchedule;
use App\Settings\BookingSettings;
use App\Settings\ClinicSettings;
use App\Support\HexColor;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

beforeEach(function () {
    $this->admin = User::factory()->create();
    $this->actingAs($this->admin);
});

it('opens every base data page', function (string $url) {
    Location::factory()->create();
    Service::factory()->create();
    WorkSchedule::factory()->create();
    ScheduleException::factory()->create();

    $this->get("/admin/{$url}")->assertOk();
})->with([
    'lokacije', 'lokacije/create',
    'usluge', 'usluge/create',
    'osoblje', 'osoblje/create',
    'raspored', 'raspored/create',
    'iznimke', 'iznimke/create',
    'opce-postavke',
]);

it('opens edit pages', function () {
    $this->get('/admin/lokacije/'.Location::factory()->create()->id.'/edit')->assertOk();
    $this->get('/admin/usluge/'.Service::factory()->create()->id.'/edit')->assertOk();
    $this->get('/admin/osoblje/'.User::factory()->create()->id.'/edit')->assertOk();
    $this->get('/admin/raspored/'.WorkSchedule::factory()->create()->id.'/edit')->assertOk();
    $this->get('/admin/iznimke/'.ScheduleException::factory()->create()->id.'/edit')->assertOk();
});

it('creates a location with a generated slug', function () {
    Livewire::test(CreateLocation::class)
        ->fillForm([
            'name' => 'Savjetovalište Centar',
            'color' => '#0891b2',
            'online_booking_enabled' => true,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Location::firstWhere('name', 'Savjetovalište Centar')->slug)->toBe('savjetovaliste-centar');
});

it('accepts only #rrggbb colours (they go into inline CSS)', function (string $page, array $data) {
    Livewire::test($page)
        ->fillForm([...$data, 'color' => 'red;background:url(x)'])
        ->call('create')
        ->assertHasFormErrors(['color' => 'regex']);
})->with([
    'location' => [CreateLocation::class, ['name' => 'Lokacija']],
    'service' => [CreateService::class, ['name' => 'Usluga']],
    'user' => [CreateUser::class, ['name' => 'Ana']],
]);

it('falls back to the default colour for a bad stored value', function () {
    expect(HexColor::orDefault('#0891b2'))->toBe('#0891b2')
        ->and(HexColor::orDefault('red;x'))->toBe(HexColor::DEFAULT)
        ->and(HexColor::orDefault(null, '#334155'))->toBe('#334155')
        ->and(LocationBadge::color(new Location(['color' => 'red;x'])))->toBe('gray');
});

it('rejects a pause end before its start', function () {
    Livewire::test(CreateLocation::class)
        ->fillForm([
            'name' => 'Lokacija',
            'online_booking_paused_from' => '2027-07-10',
            'online_booking_paused_until' => '2027-07-01',
        ])
        ->call('create')
        ->assertHasFormErrors(['online_booking_paused_until']);
});

it('creates a service assigned to locations and staff', function () {
    $location = Location::factory()->create();
    $user = User::factory()->create();

    Livewire::test(CreateService::class)
        ->fillForm([
            'name' => 'Pregled terapije',
            'duration_minutes' => 45,
            'buffer_after_minutes' => 15,
            'slot_step_minutes' => 15,
            'locations' => [$location->id],
            'users' => [$user->id],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $service = Service::firstWhere('name', 'Pregled terapije');

    expect($service->duration_minutes)->toBe(45)
        ->and($service->buffer_after_minutes)->toBe(15)
        ->and($service->slot_step_minutes)->toBe(15)
        ->and($service->min_booking_notice_hours)->toBeNull()
        ->and($service->locations->pluck('id')->all())->toBe([$location->id])
        ->and($service->users->pluck('id')->all())->toBe([$user->id]);
});

describe('staff', function () {
    it('creates a user with a hashed password', function () {
        Livewire::test(CreateUser::class)
            ->fillForm([
                'name' => 'Ana Anić',
                'email' => 'ana@example.com',
                'password' => 'dovoljno-duga-lozinka',
                'color' => '#0891b2',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $user = User::firstWhere('email', 'ana@example.com');

        expect(Hash::check('dovoljno-duga-lozinka', $user->password))->toBeTrue()
            ->and($user->is_active)->toBeTrue();
    });

    it('creates staff with all notification mails off (user request 05.12.2026.)', function () {
        Livewire::test(CreateUser::class)
            ->assertSchemaStateSet(['notify_new_booking' => false, 'notify_cancellation' => false, 'notify_daily_agenda' => false])
            ->fillForm(['name' => 'Ana Anić', 'email' => 'ana@example.com', 'password' => 'dovoljno-duga-lozinka', 'color' => '#0891b2'])
            ->call('create')
            ->assertHasNoFormErrors();

        $user = User::firstWhere('email', 'ana@example.com');
        expect($user->only(['notify_new_booking', 'notify_cancellation', 'notify_daily_agenda']))->toBe([
            'notify_new_booking' => false, 'notify_cancellation' => false, 'notify_daily_agenda' => false,
        ]);

        // Also outside the form (DB default and model default agree).
        $id = DB::table('users')->insertGetId(['name' => 'X', 'email' => 'x@example.com', 'password' => 'x', 'created_at' => now(), 'updated_at' => now()]);
        expect((bool) DB::table('users')->where('id', $id)->value('notify_daily_agenda'))->toBeFalse()
            ->and((new User)->notify_new_booking)->toBeFalse();
    });

    it('requires a strong password', function () {
        Livewire::test(CreateUser::class)
            ->fillForm(['name' => 'Ana', 'email' => 'ana@example.com', 'password' => 'kratka'])
            ->call('create')
            ->assertHasFormErrors(['password']);
    });

    it('keeps the password when left empty', function () {
        $user = User::factory()->create(['password' => 'stara-lozinka-12345']);

        Livewire::test(EditUser::class, ['record' => $user->getRouteKey()])
            ->fillForm(['name' => 'Novo Ime', 'password' => ''])
            ->call('save')
            ->assertHasNoFormErrors();

        expect(Hash::check('stara-lozinka-12345', $user->fresh()->password))->toBeTrue()
            ->and($user->fresh()->name)->toBe('Novo Ime');
    });

    it('deactivates another user but never yourself', function () {
        $other = User::factory()->create();

        Livewire::test(EditUser::class, ['record' => $other->getRouteKey()])
            ->fillForm(['is_active' => false])
            ->call('save')
            ->assertHasNoFormErrors();

        Livewire::test(EditUser::class, ['record' => $this->admin->getRouteKey()])
            ->assertFormFieldIsDisabled('is_active')
            ->call('save');

        expect($other->fresh()->is_active)->toBeFalse()
            ->and($this->admin->fresh()->is_active)->toBeTrue();
    });

    it('offers no delete action for users', function () {
        Livewire::test(EditUser::class, ['record' => User::factory()->create()->getRouteKey()])
            ->assertActionDoesNotExist('delete');
    });
});

describe('work schedule', function () {
    beforeEach(function () {
        $this->user = User::factory()->create();
        $this->location = Location::factory()->create();
        WorkSchedule::factory()->create([
            'user_id' => $this->user->id,
            'weekday' => Weekday::Monday,
            'starts_at' => '08:00',
            'ends_at' => '12:00',
        ]);
    });

    it('rejects an overlapping interval on another location', function () {
        Livewire::test(CreateWorkSchedule::class)
            ->fillForm([
                'user_id' => $this->user->id,
                'location_id' => $this->location->id,
                'weekday' => Weekday::Monday->value,
                'starts_at' => '11:00',
                'ends_at' => '15:00',
            ])
            ->call('create')
            ->assertHasFormErrors(['ends_at']);

        expect(WorkSchedule::count())->toBe(1);
    });

    it('accepts an adjacent interval', function () {
        Livewire::test(CreateWorkSchedule::class)
            ->fillForm([
                'user_id' => $this->user->id,
                'location_id' => $this->location->id,
                'weekday' => Weekday::Monday->value,
                'starts_at' => '12:00',
                'ends_at' => '16:00',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $created = WorkSchedule::latest('id')->first();

        expect($created->starts_at)->toBe('12:00:00')
            ->and($created->ends_at)->toBe('16:00:00')
            ->and($created->location_id)->toBe($this->location->id);
    });

    it('takes times from the time list (user request 11.12.2026.)', function () {
        Livewire::test(CreateWorkSchedule::class)
            ->fillForm([
                'user_id' => $this->user->id,
                'location_id' => $this->location->id,
                'weekday' => Weekday::Thursday->value,
                'starts_at' => '08:00',
                'ends_at' => '15:00',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        expect(WorkSchedule::latest('id')->first()->ends_at)->toBe('15:00:00');
    });

    it('lists times of day in steps and keeps a value outside the list', function () {
        $quarter = TimeSelect::options(15);

        expect(array_key_first($quarter))->toBe('06:00')
            ->and(array_key_last($quarter))->toBe('22:00')
            ->and($quarter)->toHaveKey('09:45')->not->toHaveKey('09:50')
            ->and(TimeSelect::options(5))->toHaveKey('15:10')
            ->and(array_keys(TimeSelect::options(15, '05:40:00'))[0])->toBe('05:40')
            ->and(TimeSelect::hourMinute('2026-12-03 08:00:00'))->toBe('08:00')
            ->and(TimeSelect::hourMinute('nije vrijeme'))->toBeNull();
    });

    it('rejects an end before the start', function () {
        Livewire::test(CreateWorkSchedule::class)
            ->fillForm([
                'user_id' => $this->user->id,
                'location_id' => $this->location->id,
                'weekday' => Weekday::Tuesday->value,
                'starts_at' => '12:00',
                'ends_at' => '10:00',
            ])
            ->call('create')
            ->assertHasFormErrors(['ends_at']);
    });

    it('does not report the edited row as its own overlap', function () {
        $schedule = WorkSchedule::first();

        Livewire::test(EditWorkSchedule::class, ['record' => $schedule->getRouteKey()])
            ->fillForm(['ends_at' => '13:00'])
            ->call('save')
            ->assertHasNoFormErrors();

        expect($schedule->fresh()->ends_at)->toBe('13:00:00');
    });

    it('keeps dates unshifted', function () {
        Livewire::test(CreateWorkSchedule::class)
            ->fillForm([
                'user_id' => $this->user->id,
                'location_id' => $this->location->id,
                'weekday' => Weekday::Friday->value,
                'starts_at' => '08:00',
                'ends_at' => '12:00',
                'valid_from' => '2027-03-01',
                'valid_until' => '2027-03-31',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $created = WorkSchedule::latest('id')->first();

        expect($created->valid_from->format('Y-m-d'))->toBe('2027-03-01')
            ->and($created->valid_until->format('Y-m-d'))->toBe('2027-03-31');

        Livewire::test(EditWorkSchedule::class, ['record' => $created->getRouteKey()])
            ->assertFormSet(['valid_from' => '2027-03-01', 'starts_at' => '08:00']);
    });
});

describe('schedule exceptions', function () {
    it('creates a whole-day closure for everyone', function () {
        Livewire::test(CreateScheduleException::class)
            ->fillForm([
                'type' => ExceptionType::Closed->value,
                'reason' => 'Edukacija',
                'date_from' => '2027-09-10',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $exception = ScheduleException::firstWhere('reason', 'Edukacija');

        expect($exception->date_until->format('Y-m-d'))->toBe('2027-09-10')
            ->and($exception->user_id)->toBeNull()
            ->and($exception->isWholeDay())->toBeTrue()
            ->and($exception->created_by)->toBe($this->admin->id);
    });

    it('requires user, location and hours for extra opening hours', function () {
        Livewire::test(CreateScheduleException::class)
            ->fillForm([
                'type' => ExceptionType::ExtraOpen->value,
                'reason' => 'Subota',
                'date_from' => '2027-09-11',
            ])
            ->call('create')
            ->assertHasFormErrors(['user_ids', 'location_id', 'time_from', 'time_until']);
    });

    it('requires both hours for a partial day', function () {
        Livewire::test(CreateScheduleException::class)
            ->fillForm([
                'type' => ExceptionType::Closed->value,
                'reason' => 'Sastanak',
                'date_from' => '2027-09-10',
                'time_from' => '10:00',
            ])
            ->call('create')
            ->assertHasFormErrors(['time_until']);
    });

    it('imports holidays from the admin', function () {
        Livewire::test(ListScheduleExceptions::class)
            ->callAction('importHolidays', data: ['year' => 2027])
            ->assertNotified();

        expect(ScheduleException::where('source', ExceptionSource::Holiday)->count())->toBe(14);
    });
});

it('saves general settings', function () {
    Livewire::test(GeneralSettings::class)
        ->assertFormSet(['booking.max_booking_days' => 60, 'clinic.retention_years' => 5])
        ->fillForm([
            'booking.max_booking_days' => 90,
            'booking.slot_step_minutes' => 30,
            'booking.online_booking_enabled' => false,
            'booking.online_booking_message' => 'Naručivanje je privremeno zatvoreno.',
            'booking.daily_agenda_time' => '07:00',
            'clinic.name' => 'FTS Savjetovalište',
            'clinic.retention_years' => 7,
        ])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertNotified();

    $booking = app(BookingSettings::class)->refresh();
    $clinic = app(ClinicSettings::class)->refresh();

    expect($booking->max_booking_days)->toBe(90)
        ->and($booking->slot_step_minutes)->toBe(30)
        ->and($booking->online_booking_enabled)->toBeFalse()
        ->and($booking->online_booking_message)->toBe('Naručivanje je privremeno zatvoreno.')
        ->and($booking->daily_agenda_time)->toBe('07:00')
        ->and($clinic->name)->toBe('FTS Savjetovalište')
        ->and($clinic->retention_years)->toBe(7);
});

it('validates general settings', function () {
    Livewire::test(GeneralSettings::class)
        ->fillForm(['booking.max_booking_days' => 0, 'clinic.name' => ''])
        ->call('save')
        ->assertHasFormErrors(['booking.max_booking_days', 'clinic.name']);
});
