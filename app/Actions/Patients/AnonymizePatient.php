<?php

namespace App\Actions\Patients;

use App\Models\Appointment;
use App\Models\Comment;
use App\Models\MailLog;
use App\Models\Patient;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * GDPR erasure (docs/07-pacijenti.md → GDPR): encrypted fields → null,
 * blind indexes deleted, answers (custom_fields), cancellation reasons and
 * comments deleted, tags removed. Appointments stay for statistics. Used on request from the
 * admin and by patients:purge-expired.
 */
final class AnonymizePatient
{
    public function __invoke(Patient $patient, ?User $by = null, ?CarbonImmutable $now = null): Patient
    {
        if ($patient->isAnonymized()) {
            return $patient;
        }

        return DB::transaction(function () use ($patient, $by, $now) {
            foreach ([...Patient::PII, ...Patient::PENDING_CONTACT] as $field) {
                $patient->{$field} = null;
            }

            $patient->anonymized_at = $now ?? CarbonImmutable::now();
            $patient->save();
            $patient->deleteBlindIndexes();

            $appointmentIds = $patient->appointments()->withTrashed()->pluck('id');

            // Free text may describe the patient; dates, services and statuses stay.
            Appointment::query()->withTrashed()->whereKey($appointmentIds)->update([
                'custom_fields' => null,
                'cancellation_reason' => null,
            ]);

            // Comments may contain health data: removed for good, not soft deleted.
            Comment::query()->withTrashed()
                ->where(fn ($q) => $q
                    ->where(fn ($q) => $q->where('commentable_type', $patient->getMorphClass())->where('commentable_id', $patient->id))
                    ->orWhere(fn ($q) => $q->where('commentable_type', (new Appointment)->getMorphClass())->whereIn('commentable_id', $appointmentIds)))
                ->forceDelete();

            $patient->tags()->detach();

            // Mail log rows stay (counts), without the address.
            MailLog::query()->where('patient_id', $patient->id)->update(['recipient_email' => null]);

            DB::table('patient_not_duplicates')
                ->where('patient_id', $patient->id)
                ->orWhere('other_patient_id', $patient->id)
                ->delete();

            activity('patients')
                ->performedOn($patient)
                ->causedBy($by)
                ->event('anonymized')
                ->log('anonymized');

            return $patient;
        });
    }
}
