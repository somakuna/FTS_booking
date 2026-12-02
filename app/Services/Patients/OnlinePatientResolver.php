<?php

namespace App\Services\Patients;

use App\Models\Patient;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Patient for an online booking (docs/05-javni-booking.md → Pacijent pri
 * online rezervaciji): an existing patient matches on (email + date of
 * birth) or (phone + date of birth). Existing data is never overwritten
 * from the public form; a different contact is only reported back.
 */
final class OnlinePatientResolver
{
    /**
     * @param  array{first_name: string, last_name: string, email: string, phone: string, date_of_birth: string}  $data
     * @return array{patient: Patient, created: bool, contact_differs: bool}
     */
    public function resolve(array $data, ?CarbonImmutable $now = null): array
    {
        $dob = Patient::parseDate($data['date_of_birth']);
        $existing = $dob ? $this->find($data['email'], $data['phone'], $dob) : null;

        if ($existing) {
            return [
                'patient' => $existing,
                'created' => false,
                'contact_differs' => mb_strtolower(trim((string) $existing->email)) !== mb_strtolower(trim($data['email']))
                    || PhoneNormalizer::normalize($existing->phone) !== PhoneNormalizer::normalize($data['phone']),
            ];
        }

        $patient = Patient::query()->create([
            'first_name' => $data['first_name'],
            'last_name' => $data['last_name'],
            'email' => $data['email'],
            'phone' => $data['phone'],
            'date_of_birth' => $dob,
            'privacy_consent_at' => $now ?? CarbonImmutable::now(),
            'last_activity_at' => $now ?? CarbonImmutable::now(),
        ]);

        return ['patient' => $patient, 'created' => true, 'contact_differs' => false];
    }

    private function find(string $email, string $phone, string $dob): ?Patient
    {
        $email = mb_strtolower(trim($email));
        $phone = PhoneNormalizer::normalize($phone);

        return Patient::query()
            ->whereNull('merged_into_id')
            ->whereNull('anonymized_at')
            ->whereBlind('date_of_birth', 'dob_idx', $dob)
            ->where(fn (Builder $q) => $q
                ->whereBlind('email', 'email_idx', $email)
                ->when($phone !== '', fn (Builder $q) => $q->orWhereBlind('phone', 'phone_idx', $phone)))
            ->orderBy('id')
            ->limit(20)
            ->get()
            // Blind indexes have false positives: check the decrypted values.
            ->first(fn (Patient $p) => $p->date_of_birth === $dob && (
                mb_strtolower(trim((string) $p->email)) === $email
                || ($phone !== '' && PhoneNormalizer::normalize($p->phone) === $phone)
            ));
    }
}
