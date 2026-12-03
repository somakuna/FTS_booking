<?php

use App\Actions\Schedules\SaveWeeklySchedule;
use App\Enums\Weekday;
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

/** Form state → comparable rows (pickers hold "Y-m-d H:i:s", selects strings). */
function formState(array $rows): array
{
    return array_map(fn (array $row) => weekRow(
        array_map('intval', $row['weekdays']),
        (int) $row['location_id'],
        substr($row['starts_at'], -8, 5),
        substr($row['ends_at'], -8, 5),
    ), array_values($rows));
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
    })->throws(ValidationException::class, 'Red 2: Utorak 13:00–17:00 preklapa se s redom 1');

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

describe('page', function () {
    it('opens from the schedule list', function () {
        $this->get('/admin/raspored')->assertOk()->assertSee('Uredi tjedni raspored');
        $this->get('/admin/raspored/tjedni?user='.$this->ana->id)->assertOk();
    });

    it('has a tooltip on every field', function () {
        $fields = collect(Livewire::test(WeeklySchedule::class)->instance()->form->getFlatFields(withHidden: true));

        expect($fields->filter(fn (Field $field) => blank($field->getHintIconTooltip()))->keys()->all())->toBe([]);
    });

    it('saves a whole week at once', function () {
        Livewire::test(WeeklySchedule::class, ['prefillUser' => $this->ana->id])
            ->assertSchemaStateSet(['user_id' => $this->ana->id, 'period' => WeeklySchedule::NEW_PERIOD])
            ->set('data.rows', [
                weekRow(['1', '2', '3', '4', '5'], $this->centar->id, '08:00', '14:00'),
                weekRow(['6'], $this->trnje->id, '09:00', '12:00'),
            ])
            ->call('save')
            ->assertHasNoErrors()
            ->assertSchemaStateSet(['period' => '|']);

        expect(WorkSchedule::query()->where('user_id', $this->ana->id)->count())->toBe(6);
    });

    it('loads the period valid today and edits it', function () {
        app(SaveWeeklySchedule::class)($this->ana, [weekRow([1, 2, 3, 4, 5], $this->centar->id, '08:00', '14:00')]);

        $page = Livewire::test(WeeklySchedule::class, ['prefillUser' => $this->ana->id])
            ->assertSchemaStateSet(['period' => '|']);

        expect(formState($page->get('data.rows')))->toBe([weekRow([1, 2, 3, 4, 5], $this->centar->id, '08:00', '14:00')]);

        $page->set('data.rows', [weekRow(['1', '3'], $this->trnje->id, '10:00', '16:00')])
            ->call('save')
            ->assertHasNoErrors();

        expect(WorkSchedule::query()->where('user_id', $this->ana->id)->pluck('weekday')->map->value->sort()->values()->all())->toBe([1, 3]);
    });

    it('saves a loaded period unchanged', function () {
        app(SaveWeeklySchedule::class)($this->ana, [weekRow([1, 2, 3, 4, 5], $this->centar->id, '08:00', '14:00')]);

        Livewire::test(WeeklySchedule::class, ['prefillUser' => $this->ana->id])
            ->call('save')
            ->assertHasNoErrors();

        expect(SaveWeeklySchedule::formRows($this->ana->id, null, null))
            ->toBe([weekRow([1, 2, 3, 4, 5], $this->centar->id, '08:00', '14:00')]);
    });

    it('shows overlap errors on the rows', function () {
        Livewire::test(WeeklySchedule::class, ['prefillUser' => $this->ana->id])
            ->set('data.rows', [
                weekRow(['1'], $this->centar->id, '08:00', '14:00'),
                weekRow(['1'], $this->trnje->id, '12:00', '16:00'),
            ])
            ->call('save')
            ->assertHasErrors(['data.rows']);

        expect(WorkSchedule::query()->count())->toBe(0);
    });

    it('switches between users and periods', function () {
        $ivo = User::factory()->create(['name' => 'Ivo']);
        app(SaveWeeklySchedule::class)($ivo, [weekRow([2], $this->trnje->id, '07:00', '13:00')]);

        $page = Livewire::test(WeeklySchedule::class, ['prefillUser' => $this->ana->id])
            ->set('data.user_id', $ivo->id)
            ->assertSchemaStateSet(['period' => '|']);

        expect(formState($page->get('data.rows')))->toBe([weekRow([2], $this->trnje->id, '07:00', '13:00')]);

        $page->set('data.period', WeeklySchedule::NEW_PERIOD)
            ->assertSchemaStateSet(['valid_from' => null, 'end_previous' => true]);
    });
});
