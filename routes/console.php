<?php

use Illuminate\Support\Facades\Schedule;

// docs/odrzavanje/02-cron-i-queue.md
Schedule::command('holidays:sync --next-year')
    ->yearlyOn(11, 1, '03:00')
    ->timezone(config('booking.timezone'));
