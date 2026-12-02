<?php

namespace App\Console\Commands;

use App\Models\Location;
use App\Models\Service;
use App\Models\User;
use App\Services\Availability\AvailabilityService;
use App\Services\Availability\BookingPolicy;
use App\Services\Availability\Slot;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * "Why are there no slots?" (docs/odrzavanje/05-problemi.md).
 * Prints every step of the availability algorithm. No patient data.
 */
#[Signature('booking:diagnose
    {--service= : Usluga (slug ili ID)}
    {--location= : Lokacija (slug ili ID)}
    {--date= : Datum (YYYY-MM-DD), zadano danas}
    {--user= : Samo ovaj korisnik (ID ili email)}')]
#[Description('Objašnjava zašto (ne) postoje slobodni termini za uslugu, lokaciju i datum')]
class BookingDiagnose extends Command
{
    public function handle(AvailabilityService $availability): int
    {
        $tz = config('booking.timezone');
        $now = CarbonImmutable::now();

        $service = $this->find(Service::class, $this->option('service'), 'usluga', '--service');
        $location = $this->find(Location::class, $this->option('location'), 'lokacija', '--location');

        if (! $service || ! $location) {
            return self::INVALID;
        }

        $user = null;

        if ($this->option('user')) {
            $value = (string) $this->option('user');
            $user = User::withTrashed()->where(is_numeric($value) ? 'id' : 'email', $value)->first();

            if (! $user) {
                $this->error('Korisnik nije pronađen.');

                return self::INVALID;
            }
        }

        $date = $this->option('date') ?: $now->setTimezone($tz)->toDateString();

        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            $this->error('Datum mora biti u obliku YYYY-MM-DD.');

            return self::INVALID;
        }

        $policy = BookingPolicy::for($service);

        $this->info("Usluga: {$service->name} ({$service->duration_minutes} min, pauza prije {$service->buffer_before_minutes} / poslije {$service->buffer_after_minutes} min, korak {$policy->slotStep()} min)");
        $this->info("Lokacija: {$location->name}");
        $this->info('Datum: '.CarbonImmutable::parse($date)->format('d.m.Y.').' · sada: '.$now->setTimezone($tz)->format('d.m.Y. H:i'));
        $this->info("Pravila (javno): najava {$policy->minBookingNotice()} h, najviše {$policy->maxBookingDays()} dana unaprijed");

        $this->newLine();
        $this->comment('1) Javni booking (prekidači + pravila)');
        $public = $availability->slots($service, $location, $date, $date, $user, public: true, now: $now, trace: fn (string $line) => $this->line('   '.$line));
        $this->summary($public, $tz);

        $this->newLine();
        $this->comment('2) Interni unos (samo raspored, iznimke i zauzetost)');
        $internal = $availability->slots($service, $location, $date, $date, $user, public: false, now: $now);
        $this->summary($internal, $tz);

        if ($public->isEmpty() && $internal->isNotEmpty()) {
            $this->newLine();
            $this->warn('Interno ima termina, javno nema: uzrok je prekidač online naručivanja ili pravilo najave/horizonta (vidi korake iznad).');
        }

        return self::SUCCESS;
    }

    /**
     * @param  Collection<int, Slot>  $slots
     */
    private function summary(Collection $slots, string $tz): void
    {
        if ($slots->isEmpty()) {
            $this->line('   <fg=red>Nema slobodnih termina.</>');

            return;
        }

        $this->line('   <fg=green>Slobodno ('.$slots->count().'):</> '.$slots
            ->map(fn (Slot $s) => $s->start->setTimezone($tz)->format('H:i').' ['.implode(',', $s->userIds).']')
            ->implode(', '));
    }

    /**
     * @template T of Model
     *
     * @param  class-string<T>  $model
     * @return T|null
     */
    private function find(string $model, mixed $value, string $label, string $option): ?Model
    {
        if (blank($value)) {
            $this->error("Navedite {$option} (slug ili ID).");

            return null;
        }

        $record = $model::withTrashed()->where(is_numeric($value) ? 'id' : 'slug', $value)->first();

        if (! $record) {
            $this->error(ucfirst($label).' "'.$value.'" nije pronađena.');

            return null;
        }

        if ($record->trashed()) {
            $this->warn(ucfirst($label).' je obrisana.');
        }

        return $record;
    }
}
