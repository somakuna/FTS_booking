<?php

use App\Actions\Schedules\SaveWeeklySchedule;
use App\Enums\Weekday;
use App\Filament\Resources\WorkSchedules\Pages\ListWorkSchedules;
use App\Filament\Resources\WorkSchedules\Pages\WeeklySchedule;
use App\Models\Location;
use App\Models\User;
use App\Models\WorkSchedule;
use Filament\Forms\Components\Field;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo('2027-03-10 08:00');
    $this->actingAs(User::factory()->create(['name' => 'Admin']));
    $this->ana = User::factory()->create(['name' => 'Ana']);
    $this->centar = Location::factory()->create(['name' => 'Centar']);
    $this->trnje = Location::factory()->create(['name' => 'Trnje']);
});

function weekRow(array $days, int $location, string $from, string $until): array
{
    return ['weekdays' => $days, 'location_id' => $location, 'starts_at' => $from, 'ends_at' => $until];
}

describe('SaveWeeklySchedule', function () {
    it('creates one row per weekday from a multi-day row', function () {
        $count = app(SaveWeeklySchedule::class)($this->ana, [
            weekRow([1, 2, 3, 4, 5], $this->centar->id, '08:00', '14:00'),
            weekRow([3], $this->trnje->id, '15:00', '19:00'),
        ]);

        expect($count)->toBe(6)
            ->and(WorkSchedule::query()->where('user_id', $this->ana->id)->count())->toBe(6)
            ->and(WorkSchedule::query()->where('weekday', Weekday::Wednesday)->pluck('starts_at')->sort()->values()->all())
            ->toBe(['08:00:00', '15:00:00']);
    });

    it('replaces the edited period and keeps other periods', function () {
        $save = app(SaveWeeklySchedule::class);
        $save($this->ana, [weekRow([1, 2], $this->centar->id, '08:00', '14:00')]);
        // Summer: extra Wednesday at another location (no clash with the permanent one).
        $save($this->ana, [weekRow([3], $this->trnje->id, '08:00', '12:00')], '2027-07-01', '2027-08-31');

        $save($this->ana, [weekRow([3, 4], $this->trnje->id, '09:00', '13:00')], '2027-07-01', '2027-08-31', replacing: ['2027-07-01', '2027-08-31']);

        expect(SaveWeeklySchedule::formRows($this->ana->id, null, null))->toBe([weekRow([1, 2], $this->centar->id, '08:00', '14:00')])
            ->and(SaveWeeklySchedule::formRows($this->ana->id, '2027-07-01', '2027-08-31'))->toBe([weekRow([3, 4], $this->trnje->id, '09:00', '13:00')])
            ->and(SaveWeeklySchedule::periods($this->ana->id))->toBe([
                '2027-07-01|2027-08-31' => '01.07.2027. – 31.08.2027.',
                '|' => 'Stalni raspored (bez ograničenja)',
            ]);
    });

    it('rejects overlapping rows within the week', function () {
        app(SaveWeeklySchedule::class)($this->ana, [
            weekRow([1, 2], $this->centar->id, '08:00', '14:00'),
            weekRow([2], $this->trnje->id, '13:00', '17:00'),
        ]);
    })->throws(ValidationException::class, 'Utorak: 08:00–14:00 i 13:00–17:00 se preklapaju.');

    it('rejects an end before the start', function () {
        app(SaveWeeklySchedule::class)($this->ana, [weekRow([1], $this->centar->id, '14:00', '08:00')]);
    })->throws(ValidationException::class, 'kraj mora biti nakon početka');

    it('edits an existing period in place', function () {
        $save = app(SaveWeeklySchedule::class);
        $save($this->ana, [weekRow([1, 2, 3, 4, 5], $this->centar->id, '08:00', '14:00')]);

        $save($this->ana, [weekRow([1, 2, 3], $this->centar->id, '09:00', '15:00')], replacing: [null, null]);

        expect(WorkSchedule::query()->where('user_id', $this->ana->id)->count())->toBe(3)
            ->and(WorkSchedule::query()->pluck('starts_at')->unique()->values()->all())->toBe(['09:00:00']);
    });

    it('ends the previous open period the day before a new one', function () {
        $save = app(SaveWeeklySchedule::class);
        $save($this->ana, [weekRow([1, 2, 3, 4, 5], $this->centar->id, '08:00', '14:00')]);

        $save($this->ana, [weekRow([1, 2, 3, 4, 5], $this->trnje->id, '10:00', '18:00')], '2028-01-01', endPrevious: true);

        $old = WorkSchedule::query()->where('location_id', $this->centar->id)->get();
        $new = WorkSchedule::query()->where('location_id', $this->trnje->id)->get();

        expect($old)->toHaveCount(5)
            ->and($old->every(fn ($row) => $row->valid_until?->format('Y-m-d') === '2027-12-31'))->toBeTrue()
            ->and($new->every(fn ($row) => $row->valid_from?->format('Y-m-d') === '2028-01-01' && $row->valid_until === null))->toBeTrue();
    });

    it('rejects a new period that clashes with another one and changes nothing', function () {
        $save = app(SaveWeeklySchedule::class);
        $save($this->ana, [weekRow([1], $this->centar->id, '08:00', '14:00')]);

        expect(fn () => $save($this->ana, [weekRow([1], $this->trnje->id, '10:00', '12:00')], '2027-07-01', '2027-08-31'))
            ->toThrow(ValidationException::class, 'preklapa se s drugim periodom');

        expect(WorkSchedule::query()->count())->toBe(1);
    });

    it('groups rows of a period back for the form', function () {
        app(SaveWeeklySchedule::class)($this->ana, [
            weekRow([1, 2, 3, 4, 5], $this->centar->id, '08:00', '14:00'),
            weekRow([3], $this->trnje->id, '15:00', '19:00'),
        ]);

        expect(SaveWeeklySchedule::formRows($this->ana->id, null, null))->toBe([
            weekRow([1, 2, 3, 4, 5], $this->centar->id, '08:00', '14:00'),
            weekRow([3], $this->trnje->id, '15:00', '19:00'),
        ]);
    });

    it('labels periods with dd.mm.yyyy. dates', function () {
        expect(SaveWeeklySchedule::periodLabel(null, null))->toBe('Stalni raspored (bez ograničenja)')
            ->and(SaveWeeklySchedule::periodLabel('2027-07-01', '2027-08-31'))->toBe('01.07.2027. – 31.08.2027.')
            ->and(SaveWeeklySchedule::periodLabel('2028-01-01', null))->toBe('Od 01.01.2028.');
    });
});

/** Form state of one day → comparable intervals (pickers hold "Y-m-d H:i:s", selects strings). */
function dayState(array $day): array
{
    return array_map(fn (array $i) => [
        'location_id' => (int) $i['location_id'],
        'starts_at' => substr($i['starts_at'], -8, 5),
        'ends_at' => substr($i['ends_at'], -8, 5),
    ], WeeklySchedule::intervalsFromState($day));
}

function interval(int $location, string $from, string $until): array
{
    return ['location_id' => $location, 'starts_at' => $from, 'ends_at' => $until];
}

/** @param  array<int, list<array>>  $days  weekday => intervals */
function weekState(array $days): array
{
    return collect(range(1, 7))->mapWithKeys(fn (int $d) => [$d => WeeklySchedule::dayState($days[$d] ?? [])])->all();
}

describe('page', function () {
    it('opens from the schedule list', function () {
        $this->get('/admin/raspored')->assertOk()->assertSee('Uredi tjedni raspored');
        $this->get('/admin/raspored/tjedni?user='.$this->ana->id)
            ->assertOk()
            ->assertSeeInOrder(['Ponedjeljak', 'Utorak', 'Srijeda', 'Četvrtak', 'Petak', 'Subota', 'Nedjelja'])
            ->assertDontSee('fi-section-header', false);
    });

    it('explains every field: own tooltip, or the column title for the day rows', function () {
        $page = Livewire::test(WeeklySchedule::class);
        $fields = collect($page->instance()->form->getFlatFields(withHidden: true));

        expect($fields->reject(fn (Field $field, string $key) => str_starts_with($key, 'days.'))
            ->filter(fn (Field $field) => blank($field->getHintIconTooltip()))->keys()->all())->toBe([]);

        foreach (WeeklySchedule::COLUMN_TIPS as $title => $tip) {
            $page->assertSee($title)->assertSeeHtml(e($tip));
        }
    });

    it('starts a new period with Monday–Friday 08:00–16:00', function () {
        Location::query()->whereKey($this->trnje->id)->delete();

        $page = Livewire::test(WeeklySchedule::class, ['prefillUser' => $this->ana->id])
            ->assertSchemaStateSet(['user_id' => $this->ana->id, 'period' => WeeklySchedule::NEW_PERIOD]);

        expect(dayState($page->get('data.days.1')))->toBe([interval($this->centar->id, '08:00', '16:00')])
            ->and(dayState($page->get('data.days.5')))->toBe([interval($this->centar->id, '08:00', '16:00')])
            ->and($page->get('data.days.6.works'))->toBeFalse();
    });

    it('saves different hours for each day', function () {
        $week = [
            1 => [interval($this->centar->id, '08:00', '14:00')],
            2 => [interval($this->centar->id, '12:00', '20:00')],
            3 => [interval($this->centar->id, '08:00', '12:00'), interval($this->trnje->id, '15:00', '19:00')],
            4 => [],
            5 => [interval($this->trnje->id, '07:00', '13:00')],
            6 => [],
            7 => [],
        ];

        Livewire::test(WeeklySchedule::class, ['prefillUser' => $this->ana->id])
            ->set('data.days', weekState($week))
            ->call('save')
            ->assertHasNoErrors()
            ->assertSchemaStateSet(['period' => '|']);

        expect(SaveWeeklySchedule::dayIntervals($this->ana->id, null, null))->toBe($week);
    });

    it('requires location and times on a working day', function () {
        Livewire::test(WeeklySchedule::class, ['prefillUser' => $this->ana->id])
            ->set('data.days', weekState([1 => [interval($this->centar->id, '08:00', '14:00')]]))
            ->set('data.days.2.works', true)
            ->call('save')
            ->assertHasFormErrors(['days.2.location_id', 'days.2.starts_at', 'days.2.ends_at']);

        expect(WorkSchedule::query()->count())->toBe(0);
    });

    it('copies Monday to Tuesday–Friday', function () {
        $page = Livewire::test(WeeklySchedule::class, ['prefillUser' => $this->ana->id])
            ->set('data.days.1', WeeklySchedule::dayState([interval($this->trnje->id, '09:00', '13:00')]))
            ->call('copyDay', Weekday::Monday, [Weekday::Tuesday, Weekday::Wednesday, Weekday::Thursday, Weekday::Friday]);

        foreach ([2, 3, 4, 5] as $day) {
            expect(dayState($page->get("data.days.{$day}")))->toBe([interval($this->trnje->id, '09:00', '13:00')]);
        }

        expect($page->get('data.days.6.works'))->toBeFalse();
    });

    it('loads the period valid today and saves it unchanged', function () {
        app(SaveWeeklySchedule::class)($this->ana, [weekRow([1, 2, 3, 4, 5], $this->centar->id, '08:00', '14:00')]);

        $page = Livewire::test(WeeklySchedule::class, ['prefillUser' => $this->ana->id])
            ->assertSchemaStateSet(['period' => '|']);

        expect(dayState($page->get('data.days.3')))->toBe([interval($this->centar->id, '08:00', '14:00')]);

        $page->call('save')->assertHasNoErrors();

        expect(SaveWeeklySchedule::formRows($this->ana->id, null, null))
            ->toBe([weekRow([1, 2, 3, 4, 5], $this->centar->id, '08:00', '14:00')]);
    });

    it('shows overlap errors and saves nothing', function () {
        Livewire::test(WeeklySchedule::class, ['prefillUser' => $this->ana->id])
            ->set('data.days', weekState([1 => [interval($this->centar->id, '08:00', '14:00'), interval($this->trnje->id, '12:00', '16:00')]]))
            ->call('save')
            ->assertHasErrors(['data.days'])
            ->assertNotified('Raspored nije spremljen');

        expect(WorkSchedule::query()->count())->toBe(0);
    });

    it('refuses to edit a period with more than two intervals in a day', function () {
        app(SaveWeeklySchedule::class)($this->ana, [
            weekRow([1], $this->centar->id, '07:00', '09:00'),
            weekRow([1], $this->centar->id, '10:00', '12:00'),
            weekRow([1], $this->trnje->id, '13:00', '15:00'),
        ]);

        Livewire::test(WeeklySchedule::class, ['prefillUser' => $this->ana->id])
            ->assertSee('više od dva vremena')
            ->call('save')
            ->assertForbidden();

        expect(WorkSchedule::query()->count())->toBe(3);
    });

    it('switches between users and periods', function () {
        $ivo = User::factory()->create(['name' => 'Ivo']);
        app(SaveWeeklySchedule::class)($ivo, [weekRow([2], $this->trnje->id, '07:00', '13:00')]);

        $page = Livewire::test(WeeklySchedule::class, ['prefillUser' => $this->ana->id])
            ->set('data.user_id', $ivo->id)
            ->assertSchemaStateSet(['period' => '|']);

        expect(dayState($page->get('data.days.2')))->toBe([interval($this->trnje->id, '07:00', '13:00')])
            ->and($page->get('data.days.1.works'))->toBeFalse();

        $page->set('data.period', WeeklySchedule::NEW_PERIOD)
            ->assertSchemaStateSet(['valid_from' => null, 'end_previous' => true]);
    });
});

it('shows each staff group in the list in the staff member\'s colour, escaped and only with a valid colour', function () {
    $ana = User::factory()->create(['name' => 'Ana <b>Horvat</b>', 'color' => '#7c3aed']);
    $ivo = User::factory()->create(['name' => 'Ivo', 'color' => 'red;x:y']); // fits char(7) on MariaDB
    WorkSchedule::factory()->create(['user_id' => $ana->id]);
    WorkSchedule::factory()->create(['user_id' => $ivo->id]);

    Livewire::test(ListWorkSchedules::class)
        ->assertSeeHtml('<span style="color:#7c3aed">Ana &lt;b&gt;Horvat&lt;/b&gt;</span>')
        ->assertDontSeeHtml('red;x:y');
});
