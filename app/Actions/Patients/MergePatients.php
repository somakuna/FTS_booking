<?php

namespace App\Actions\Patients;

use App\Models\Comment;
use App\Models\Patient;
use App\Models\Tag;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Merges a duplicate into the main record (docs/07-pacijenti.md →
 * Spajanje). Appointments, comments and tags move to the main record; the
 * duplicate gets merged_into_id and a soft delete. The activity log gets
 * ids only.
 */
final class MergePatients
{
    /**
     * @param  array<string, 'primary'|'duplicate'>  $choices  PII field => whose value to keep (default: primary;
     *                                                         an empty primary value is filled from the duplicate)
     */
    public function __invoke(Patient $primary, Patient $duplicate, array $choices = [], ?User $by = null): Patient
    {
        if ($primary->is($duplicate)) {
            throw new InvalidArgumentException('A patient cannot be merged with itself.');
        }

        if ($primary->isAnonymized() || $duplicate->isAnonymized() || $duplicate->merged_into_id !== null) {
            throw new InvalidArgumentException('Anonymized or already merged patients cannot be merged.');
        }

        return DB::transaction(function () use ($primary, $duplicate, $choices, $by) {
            foreach (Patient::PII as $field) {
                $useDuplicate = ($choices[$field] ?? 'primary') === 'duplicate' || blank($primary->{$field});

                if ($useDuplicate && filled($duplicate->{$field})) {
                    $primary->{$field} = $duplicate->{$field};
                }
            }

            // A contact waiting on the duplicate moves with its "provjeri-kontakt" tag.
            if (! $primary->hasPendingContact() && $duplicate->hasPendingContact()) {
                $primary->forceFill($duplicate->only(Patient::PENDING_CONTACT));
            }

            $primary->privacy_consent_at = self::earliest($primary->privacy_consent_at, $duplicate->privacy_consent_at);
            $primary->last_activity_at = self::latest($primary->last_activity_at, $duplicate->last_activity_at);
            $primary->save();

            $duplicate->appointments()->withTrashed()->update(['patient_id' => $primary->id]);

            Comment::query()->withTrashed()
                ->where('commentable_type', $duplicate->getMorphClass())
                ->where('commentable_id', $duplicate->id)
                ->update(['commentable_id' => $primary->id]);

            $primary->attachTags($duplicate->tagsWithType(Tag::TYPE_PATIENT), Tag::TYPE_PATIENT);
            $duplicate->detachTags($duplicate->tags);

            // The tag only means something with a contact behind it.
            if (! $primary->hasPendingContact()) {
                $primary->detachTag(Patient::CHECK_CONTACT_TAG, Tag::TYPE_PATIENT);
            }

            DB::table('patient_not_duplicates')
                ->where('patient_id', $duplicate->id)
                ->orWhere('other_patient_id', $duplicate->id)
                ->delete();

            // Plain update: no need to re-encrypt the duplicate's PII.
            Patient::query()->whereKey($duplicate->id)->update(['merged_into_id' => $primary->id]);
            $duplicate->refresh()->delete();

            activity('patients')
                ->performedOn($primary)
                ->causedBy($by)
                ->withProperties(['merged_patient_id' => $duplicate->id])
                ->event('merged')
                ->log('merged');

            return $primary;
        });
    }

    private static function earliest(?CarbonImmutable $a, ?CarbonImmutable $b): ?CarbonImmutable
    {
        return $a && $b ? ($a->lt($b) ? $a : $b) : ($a ?? $b);
    }

    private static function latest(?CarbonImmutable $a, ?CarbonImmutable $b): ?CarbonImmutable
    {
        return $a && $b ? ($a->gt($b) ? $a : $b) : ($a ?? $b);
    }
}
