<?php

use App\Enums\ExceptionSource;
use App\Models\ScheduleException;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;

function productionConfig(): void
{
    app()['env'] = 'production';

    config([
        'app.debug' => false,
        'app.url' => 'https://booking.ustanova.hr',
        'session.secure' => true,
        'logging.default' => 'daily',
        'logging.channels.daily.level' => 'warning',
        'mail.default' => 'smtp',
        'mail.from.address' => 'noreply@ustanova.hr',
        'services.turnstile.key' => '0x4AAAAAAAreal-site',
        'services.turnstile.secret' => '0x4AAAAAAAreal-secret-value',
        'backup.backup.password' => 'tajna-lozinka-arhive',
        'queue.default' => 'database',
    ]);
}

afterEach(fn () => app()['env'] = 'testing');

it('passes with production settings and prints no secret values', function () {
    productionConfig();
    User::factory()->create(['is_active' => true]);
    ScheduleException::factory()->create([
        'source' => ExceptionSource::Holiday,
        'date_from' => now()->startOfYear()->addDays(5)->toDateString(),
        'date_until' => now()->startOfYear()->addDays(5)->toDateString(),
    ]);

    $this->artisan('app:check-production')
        ->doesntExpectOutputToContain('GREŠKA')
        ->doesntExpectOutputToContain('tajna-lozinka-arhive')
        ->doesntExpectOutputToContain('real-secret-value')
        ->assertSuccessful();
});

it('fails on development settings', function (string $key, mixed $value, string $label) {
    productionConfig();
    User::factory()->create();
    config([$key => $value]);

    $this->artisan('app:check-production')
        ->expectsOutputToContain($label)
        ->assertFailed();
})->with([
    'debug' => ['app.debug', true, 'APP_DEBUG'],
    'http' => ['app.url', 'http://booking.ustanova.hr', 'HTTPS'],
    'cookie' => ['session.secure', null, 'SESSION_SECURE_COOKIE'],
    'mail log' => ['mail.default', 'log', 'MAIL_MAILER'],
    'example sender' => ['mail.from.address', 'noreply@example.com', 'MAIL_FROM_ADDRESS'],
    'turnstile test key' => ['services.turnstile.key', '1x00000000000000000000AA', 'TURNSTILE'],
]);

it('fails when queued jobs wait too long', function () {
    productionConfig();
    User::factory()->create();
    DB::table('jobs')->insert([
        'queue' => 'default', 'payload' => '{}', 'attempts' => 0,
        'available_at' => now()->subHour()->getTimestamp(), 'created_at' => now()->subHour()->getTimestamp(),
    ]);

    $this->artisan('app:check-production')
        ->expectsOutputToContain('cron')
        ->assertFailed();
});

it('schedules no backup: Plesk does it (decision 24)', function () {
    app()['env'] = 'production';

    $backups = collect(app(Schedule::class)->events())
        ->filter(fn ($event) => str_contains((string) $event->command, 'backup:'));

    expect($backups)->toBeEmpty();
});

it('only warns about a missing archive password (manual backups only)', function () {
    productionConfig();
    User::factory()->create();
    config(['backup.backup.password' => null]);

    $this->artisan('app:check-production')
        ->expectsOutputToContain('BACKUP_ARCHIVE_PASSWORD')
        ->assertSuccessful();
});

it('leaves sessions and cache out of the database dump', function () {
    expect(config('database.connections.mysql.dump.exclude_tables'))
        ->toBe(['sessions', 'cache', 'cache_locks'])
        ->and(config('database.connections.mariadb.dump.exclude_tables'))
        ->toBe(['sessions', 'cache', 'cache_locks']);
});
