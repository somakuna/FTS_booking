<?php

use App\Enums\ExceptionSource;
use App\Enums\ExceptionType;
use App\Models\ScheduleException;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;

it('imports Croatian holidays as whole-day closures for everyone', function () {
    $this->artisan('holidays:sync 2027')->assertSuccessful();

    $holidays = ScheduleException::where('source', ExceptionSource::Holiday)->orderBy('date_from')->get();

    expect($holidays)->toHaveCount(14)
        ->and($holidays->every(fn (ScheduleException $h) => $h->type === ExceptionType::Closed
            && $h->user_id === null
            && $h->location_id === null
            && $h->isWholeDay()))->toBeTrue()
        ->and($holidays->firstWhere(fn ($h) => $h->date_from->format('Y-m-d') === '2027-05-27')->reason)->toBe('Tijelovo')
        ->and($holidays->firstWhere(fn ($h) => $h->date_from->format('Y-m-d') === '2027-03-29')->reason)->toBe('Uskršnji ponedjeljak');
});

it('is idempotent and does not restore a holiday deleted by hand', function () {
    $this->artisan('holidays:sync 2027')->assertSuccessful();

    ScheduleException::where('source', ExceptionSource::Holiday)->where('date_from', '2027-11-01')->first()->delete();

    $this->artisan('holidays:sync 2027')
        ->expectsOutputToContain('dodano 0, već postoji 13, ručno obrisano (preskočeno) 1')
        ->assertSuccessful();

    expect(ScheduleException::where('source', ExceptionSource::Holiday)->count())->toBe(13)
        ->and(ScheduleException::withTrashed()->where('source', ExceptionSource::Holiday)->count())->toBe(14);
});

it('does not touch manual exceptions on the same day', function () {
    $manual = ScheduleException::factory()->create(['date_from' => '2027-12-25', 'date_until' => '2027-12-25', 'reason' => 'Zatvoreno']);

    $this->artisan('holidays:sync 2027')->assertSuccessful();

    expect($manual->fresh()->reason)->toBe('Zatvoreno')
        ->and($manual->fresh()->source)->toBe(ExceptionSource::Manual)
        ->and(ScheduleException::where('date_from', '2027-12-25')->count())->toBe(2);
});

it('syncs the next year with --next-year', function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-01 03:00', 'Europe/Zagreb'));

    $this->artisan('holidays:sync --next-year')->assertSuccessful();

    expect(ScheduleException::where('date_from', '2027-01-01')->exists())->toBeTrue();
});

it('schedules the next-year sync on 1 November', function () {
    $event = collect(app(Schedule::class)->events())
        ->first(fn ($e) => str_contains($e->command, 'holidays:sync --next-year'));

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('0 3 1 11 *')
        ->and($event->timezone)->toBe('Europe/Zagreb');
});

it('deletes holidays and exceptions that ended over 2 years ago, monthly (user request 03.12.2026.)', function () {
    $this->travelTo(CarbonImmutable::parse('2029-06-15 12:00', 'Europe/Zagreb'));

    $old = ScheduleException::factory()->create(['date_from' => '2027-01-01', 'date_until' => '2027-01-01']);
    $oldTrashed = ScheduleException::factory()->create(['date_from' => '2027-03-01', 'date_until' => '2027-03-05']);
    $oldTrashed->delete();
    $recent = ScheduleException::factory()->create(['date_from' => '2027-06-10', 'date_until' => '2027-06-20']);
    $future = ScheduleException::factory()->create(['date_from' => '2029-12-25', 'date_until' => '2029-12-25']);

    $this->artisan('model:prune', ['--model' => [ScheduleException::class]])->assertSuccessful();

    expect(ScheduleException::withTrashed()->pluck('id')->sort()->values()->all())
        ->toBe(collect([$recent->id, $future->id])->sort()->values()->all());

    $scheduled = collect(app(Schedule::class)->events())
        ->first(fn ($event) => str_contains((string) $event->command, 'model:prune'));
    expect((string) $scheduled?->command)->toContain('ScheduleException');
});
