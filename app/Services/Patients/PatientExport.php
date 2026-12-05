<?php

namespace App\Services\Patients;

use App\Models\Appointment;
use App\Models\Patient;
use App\Models\Tag;
use App\Models\User;
use Carbon\CarbonImmutable;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * GDPR right of access (docs/07-pacijenti.md → GDPR): the patient's data,
 * appointments and answers to extra questions as JSON. Internal comments
 * are not included (open question in docs/13-odluke.md). The file name
 * carries only the id; the export is recorded in the activity log.
 */
final class PatientExport
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Patient $patient): array
    {
        $tz = config('booking.timezone');
        $local = fn (?CarbonImmutable $d) => $d?->setTimezone($tz)->format('Y-m-d H:i');

        return [
            'izvezeno' => CarbonImmutable::now($tz)->format('Y-m-d H:i'),
            'pacijent' => [
                'ime' => $patient->first_name,
                'prezime' => $patient->last_name,
                'datum_rodenja' => $patient->date_of_birth,
                'telefon' => $patient->phone,
                'email' => $patient->email,
                // Given at an online booking, not yet checked by staff.
                'novi_kontakt_neprovjeren' => $patient->hasPendingContact()
                    ? ['email' => $patient->pending_email, 'telefon' => $patient->pending_phone]
                    : null,
                'privola' => $local($patient->privacy_consent_at),
                'tagovi' => $patient->tagsWithType(Tag::TYPE_PATIENT)->pluck('name')->all(),
            ],
            'termini' => $patient->appointments()
                ->with(['service', 'location', 'user'])
                ->orderBy('starts_at')
                ->get()
                ->map(fn (Appointment $a) => [
                    'pocetak' => $local($a->starts_at),
                    'kraj' => $local($a->ends_at),
                    'usluga' => $a->service?->name,
                    'lokacija' => $a->location?->name,
                    'djelatnik' => $a->user?->name,
                    'status' => $a->status->getLabel(),
                    'izvor' => $a->source->getLabel(),
                    'otkazano' => $local($a->cancelled_at),
                    'razlog_otkazivanja' => $a->cancellation_reason,
                    'odgovori' => collect($a->custom_fields ?? [])
                        ->map(fn (array $f) => ['pitanje' => $f['label'], 'odgovor' => $f['value']])
                        ->values()
                        ->all(),
                ])
                ->all(),
        ];
    }

    public function download(Patient $patient, ?User $by): StreamedResponse
    {
        activity('export')
            ->performedOn($patient)
            ->causedBy($by)
            ->event('gdpr_export')
            ->log('gdpr_export');

        $json = json_encode($this->toArray($patient), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        return response()->streamDownload(fn () => print ($json), "pacijent-{$patient->id}.json", [
            'Content-Type' => 'application/json; charset=UTF-8',
        ]);
    }
}
