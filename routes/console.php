<?php

use Illuminate\Support\Facades\Schedule;

// docs/odrzavanje/02-cron-i-queue.md
Schedule::command('holidays:sync --next-year')
    ->yearlyOn(11, 1, '03:00')
    ->timezone(config('booking.timezone'));

// docs/05-javni-booking.md: unconfirmed online bookings
Schedule::command('booking:expire-pending')
    ->everyFiveMinutes()
    ->withoutOverlapping();

// docs/08-emailovi.md
Schedule::command('booking:send-reminders')
    ->everyFiveMinutes()
    ->withoutOverlapping();

Schedule::command('booking:daily-agenda')
    ->everyFiveMinutes()
    ->withoutOverlapping();

// docs/07-pacijenti.md: GDPR retention
Schedule::command('patients:purge-expired')
    ->monthlyOn(1, '03:30')
    ->timezone(config('booking.timezone'))
    ->withoutOverlapping();

// Housekeeping (docs/odrzavanje/02-cron-i-queue.md)
Schedule::command('activitylog:clean')
    ->weeklyOn(0, '04:00')
    ->timezone(config('booking.timezone'));

Schedule::command('queue:prune-failed --hours=720')
    ->weeklyOn(0, '04:10')
    ->timezone(config('booking.timezone'));

// Database-only backup (docs/odrzavanje/04-backup-i-kljucevi.md); production only
Schedule::command('backup:clean')
    ->dailyAt('01:30')
    ->timezone(config('booking.timezone'))
    ->environments('production');

Schedule::command('backup:run --only-db')
    ->dailyAt('02:00')
    ->timezone(config('booking.timezone'))
    ->environments('production')
    ->withoutOverlapping();

Schedule::command('backup:monitor')
    ->dailyAt('08:00')
    ->timezone(config('booking.timezone'))
    ->environments('production');

// Queue without a supervisor (docs/odrzavanje/02-cron-i-queue.md, odluka 5)
Schedule::command('queue:work --stop-when-empty --max-time=50 --tries=3')
    ->everyMinute()
    ->withoutOverlapping();
