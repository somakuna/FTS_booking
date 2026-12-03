<?php

namespace App\Console\Commands;

use App\Models\Patient;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Recomputes all patient blind indexes (docs/07-pacijenti.md). Needed after
 * a change of normalization/transformations or of
 * `booking.fast_blind_index`. With the slow hash it takes ~0.4 s per patient.
 * Anonymized patients have no indexes and are skipped.
 */
#[Signature('patients:reindex')]
#[Description('Ponovno izračunava blind indexe pacijenata (pretraga)')]
class ReindexPatients extends Command
{
    public function handle(): int
    {
        $query = Patient::query()->withTrashed()->whereNull('anonymized_at');
        $bar = $this->output->createProgressBar($query->count());

        $query->lazyById(100)->each(function (Patient $patient) use ($bar) {
            DB::transaction(function () use ($patient) {
                $patient->deleteBlindIndexes();
                $patient->updateBlindIndexes();
            });
            $bar->advance();
        });

        $bar->finish();
        $this->newLine();
        $this->info('Indeksi su ažurirani.');

        return self::SUCCESS;
    }
}
