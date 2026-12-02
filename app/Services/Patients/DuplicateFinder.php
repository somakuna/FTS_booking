<?php

namespace App\Services\Patients;

use App\Models\Patient;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Possible duplicates (docs/07-pacijenti.md → Duplikati): same phone, or same
 * email, or same first name + last name + date of birth. Blind-index matches
 * are verified after decryption.
 */
final class DuplicateFinder
{
    /**
     * Existing patients that look like the given (not yet saved) data —
     * shown when staff create a new patient.
     *
     * @param  array{first_name?: ?string, last_name?: ?string, email?: ?string, phone?: ?string, date_of_birth?: mixed}  $data
     * @return Collection<int, Patient>
     */
    public function similarTo(array $data, ?int $exceptId = null): Collection
    {
        $probe = (new Patient)->fill(array_intersect_key($data, array_flip(Patient::PII)));

        $query = Patient::query()
            ->whereNull('merged_into_id')
            ->whereNull('anonymized_at')
            ->when($exceptId, fn (Builder $q) => $q->whereKeyNot($exceptId));

        $conditions = 0;

        $query->where(function (Builder $q) use ($probe, &$conditions) {
            if (PhoneNormalizer::normalize($probe->phone) !== '') {
                $q->orWhereBlind('phone', 'phone_idx', $probe->phone);
                $conditions++;
            }

            if (filled($probe->email)) {
                $q->orWhereBlind('email', 'email_idx', $probe->email);
                $conditions++;
            }

            if (filled($probe->first_name) && filled($probe->last_name) && filled($probe->date_of_birth)) {
                $q->orWhere(fn (Builder $q) => $q
                    ->whereBlind('first_name', 'first_name_idx', $probe->first_name)
                    ->whereBlind('last_name', 'last_name_idx', $probe->last_name)
                    ->whereBlind('date_of_birth', 'dob_idx', $probe->date_of_birth));
                $conditions++;
            }
        });

        if ($conditions === 0) {
            return collect();
        }

        return $query->limit(100)->get()
            ->filter(fn (Patient $candidate) => self::reasons($probe, $candidate) !== [])
            ->values();
    }

    /**
     * All possible duplicate pairs, excluding pairs marked "not a duplicate".
     *
     * @return Collection<int, array{patient: Patient, other: Patient, reasons: list<string>}>
     */
    public function pairs(int $limit = 200): Collection
    {
        $type = (new Patient)->getMorphClass();

        $single = DB::table('blind_indexes as a')
            ->join('blind_indexes as b', function ($join) {
                $join->on('b.indexable_type', '=', 'a.indexable_type')
                    ->on('b.name', '=', 'a.name')
                    ->on('b.value', '=', 'a.value')
                    ->on('b.indexable_id', '>', 'a.indexable_id');
            })
            ->where('a.indexable_type', $type)
            ->whereIn('a.name', ['phone_idx', 'email_idx'])
            ->select('a.indexable_id as p1', 'b.indexable_id as p2');

        $composite = DB::table('blind_indexes as a1')
            ->join('blind_indexes as b1', function ($join) {
                $join->on('b1.indexable_type', '=', 'a1.indexable_type')
                    ->on('b1.name', '=', 'a1.name')
                    ->on('b1.value', '=', 'a1.value')
                    ->on('b1.indexable_id', '>', 'a1.indexable_id');
            });

        foreach (['first_name_idx' => 2, 'dob_idx' => 3] as $name => $n) {
            $composite
                ->join("blind_indexes as a{$n}", fn ($j) => $j->on("a{$n}.indexable_id", '=', 'a1.indexable_id')
                    ->on("a{$n}.indexable_type", '=', 'a1.indexable_type')
                    ->where("a{$n}.name", '=', $name))
                ->join("blind_indexes as b{$n}", fn ($j) => $j->on("b{$n}.indexable_id", '=', 'b1.indexable_id')
                    ->on("b{$n}.indexable_type", '=', 'b1.indexable_type')
                    ->where("b{$n}.name", '=', $name)
                    ->on("b{$n}.value", '=', "a{$n}.value"));
        }

        $composite->where('a1.indexable_type', $type)
            ->where('a1.name', 'last_name_idx')
            ->select('a1.indexable_id as p1', 'b1.indexable_id as p2');

        $ignored = DB::table('patient_not_duplicates')
            ->get(['patient_id', 'other_patient_id'])
            ->map(fn ($row) => $row->patient_id.'-'.$row->other_patient_id)
            ->flip();

        $candidatePairs = $single->union($composite)->limit($limit * 5)->get()
            ->map(fn ($row) => [min($row->p1, $row->p2), max($row->p1, $row->p2)])
            ->unique(fn (array $pair) => $pair[0].'-'.$pair[1])
            ->reject(fn (array $pair) => $ignored->has($pair[0].'-'.$pair[1]));

        $patients = Patient::query()
            ->whereNull('merged_into_id')
            ->whereNull('anonymized_at')
            ->whereKey($candidatePairs->flatten()->unique()->all())
            ->get()
            ->keyBy('id');

        return $candidatePairs
            ->map(function (array $pair) use ($patients) {
                $patient = $patients->get($pair[0]);
                $other = $patients->get($pair[1]);

                if (! $patient || ! $other) {
                    return null;
                }

                $reasons = self::reasons($patient, $other);

                return $reasons === [] ? null : ['patient' => $patient, 'other' => $other, 'reasons' => $reasons];
            })
            ->filter()
            ->take($limit)
            ->values();
    }

    public function markNotDuplicate(Patient $a, Patient $b, ?User $by = null): void
    {
        DB::table('patient_not_duplicates')->insertOrIgnore([
            'patient_id' => min($a->id, $b->id),
            'other_patient_id' => max($a->id, $b->id),
            'created_by' => $by?->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * Why two (decrypted) patients look alike: phone | email | name_dob.
     *
     * @return list<string>
     */
    public static function reasons(Patient $a, Patient $b): array
    {
        $reasons = [];

        $phone = PhoneNormalizer::normalize($a->phone);
        if ($phone !== '' && $phone === PhoneNormalizer::normalize($b->phone)) {
            $reasons[] = 'phone';
        }

        $email = mb_strtolower(trim((string) $a->email));
        if ($email !== '' && $email === mb_strtolower(trim((string) $b->email))) {
            $reasons[] = 'email';
        }

        if ($a->date_of_birth !== null
            && $a->date_of_birth === $b->date_of_birth
            && NameNormalizer::normalize($a->first_name) !== ''
            && NameNormalizer::normalize($a->first_name) === NameNormalizer::normalize($b->first_name)
            && NameNormalizer::normalize($a->last_name) === NameNormalizer::normalize($b->last_name)) {
            $reasons[] = 'name_dob';
        }

        return $reasons;
    }
}
