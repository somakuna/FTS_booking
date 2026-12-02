<?php

namespace App\Console\Commands;

use App\Actions\Schedules\SyncHolidays;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('holidays:sync {year? : Godina (zadano: tekuća)} {--next-year : Sinkroniziraj sljedeću godinu}')]
#[Description('Uvozi hrvatske blagdane kao neradne dane za sve korisnike i lokacije')]
class HolidaysSync extends Command
{
    public function handle(SyncHolidays $sync): int
    {
        $currentYear = CarbonImmutable::now(config('booking.timezone'))->year;

        $year = $this->option('next-year')
            ? $currentYear + 1
            : (int) ($this->argument('year') ?? $currentYear);

        if ($year < 2000 || $year > 2100) {
            $this->error('Neispravna godina.');

            return self::INVALID;
        }

        $result = $sync($year);

        $this->info("Blagdani {$year}: dodano {$result['created']}, već postoji {$result['existing']}, ručno obrisano (preskočeno) {$result['deleted']}.");
        $this->line('Popis provjerite u adminu: Postavke > Neradni dani i iznimke.');

        return self::SUCCESS;
    }
}
