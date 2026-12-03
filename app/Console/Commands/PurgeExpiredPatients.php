<?php

namespace App\Console\Commands;

use App\Actions\Patients\AnonymizePatient;
use App\Models\Patient;
use App\Settings\ClinicSettings;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

/**
 * GDPR retention (docs/07-pacijenti.md → Rok čuvanja): patients without
 * activity for `retention_years` are anonymized. A patient with an
 * appointment after the cutoff is kept even if last_activity_at is older.
 * Runs monthly; the result is written to the activity log (count only).
 */
#[Signature('patients:purge-expired {--dry-run : Samo prikaži koliko bi pacijenata bilo anonimizirano}')]
#[Description('Anonimizira pacijente kojima je istekao rok čuvanja podataka')]
class PurgeExpiredPatients extends Command
{
    public function handle(ClinicSettings $clinic, AnonymizePatient $anonymize): int
    {
        if ($clinic->retention_years < 1) {
            $this->error('Rok čuvanja nije postavljen (Postavke > Opće postavke).');

            return self::FAILURE;
        }

        $now = CarbonImmutable::now();
        $cutoff = $now->setTimezone(config('booking.timezone'))->subYears($clinic->retention_years)->utc();
        $query = self::expired($cutoff->format('Y-m-d H:i:s'));

        if ($this->option('dry-run')) {
            $this->info('Za anonimizaciju: '.$query->count().' (rok '.$clinic->retention_years.' god.)');

            return self::SUCCESS;
        }

        $count = 0;

        $query->lazyById(50)->each(function (Patient $patient) use ($anonymize, $now, &$count) {
            $anonymize($patient, null, $now);
            $count++;
        });

        activity('patients')
            ->event('purge-expired')
            ->withProperties(['count' => $count, 'retention_years' => $clinic->retention_years])
            ->log('purge-expired');

        $this->info("Anonimizirano: {$count}");

        return self::SUCCESS;
    }

    /**
     * Not anonymized, merged duplicates included (they still hold PII).
     *
     * @return Builder<Patient>
     */
    public static function expired(string $cutoffUtc): Builder
    {
        return Patient::query()
            ->withTrashed()
            ->whereNull('anonymized_at')
            ->where(fn (Builder $query) => $query
                ->where('last_activity_at', '<', $cutoffUtc)
                ->orWhere(fn (Builder $query) => $query->whereNull('last_activity_at')->where('created_at', '<', $cutoffUtc)))
            ->whereDoesntHave('appointments', fn (Builder $query) => $query->withTrashed()->where('starts_at', '>=', $cutoffUtc));
    }
}
