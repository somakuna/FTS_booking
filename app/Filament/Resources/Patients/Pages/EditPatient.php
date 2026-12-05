<?php

namespace App\Filament\Resources\Patients\Pages;

use App\Filament\Resources\Patients\PatientResource;
use App\Models\Patient;
use App\Services\Patients\PhoneNormalizer;
use Filament\Resources\Pages\EditRecord;

class EditPatient extends EditRecord
{
    protected static string $resource = PatientResource::class;

    /** Staff changed email or phone by hand: a waiting online contact is settled. */
    private bool $contactEdited = false;

    protected function mutateFormDataBeforeSave(array $data): array
    {
        /** @var Patient $patient */
        $patient = $this->getRecord();

        $this->contactEdited = mb_strtolower(trim((string) ($data['email'] ?? ''))) !== mb_strtolower((string) $patient->email)
            || PhoneNormalizer::normalize($data['phone'] ?? null) !== PhoneNormalizer::normalize($patient->phone);

        return $data;
    }

    protected function afterSave(): void
    {
        /** @var Patient $patient */
        $patient = $this->getRecord();

        if ($this->contactEdited && $patient->hasPendingContact()) {
            $patient->resolvePendingContact();
        }
    }

    protected function getRedirectUrl(): string
    {
        return PatientResource::getUrl('view', ['record' => $this->getRecord()]);
    }
}
