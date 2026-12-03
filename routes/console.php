<?php

use App\Models\ScheduleException;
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

// Holidays/exceptions that ended over 2 years ago (config booking.schedule_exceptions_keep_years)
Schedule::command('model:prune', ['--model' => [ScheduleException::class]])
    ->monthlyOn(1, '03:45')
    ->timezone(config('booking.timezone'));

// Housekeeping (docs/odrzavanje/02-cron-i-queue.md)
Schedule::command('activitylog:clean')
    ->weeklyOn(0, '04:00')
    ->timezone(config('booking.timezone'));

Schedule::command('queue:prune-failed --hours=720')
    ->weeklyOn(0, '04:10')
    ->timezone(config('booking.timezone'));

// Queue without a supervisor (docs/odrzavanje/02-cron-i-queue.md, odluka 5)
Schedule::command('queue:work --stop-when-empty --max-time=50 --tries=3')
    ->everyMinute()
    ->withoutOverlapping();
