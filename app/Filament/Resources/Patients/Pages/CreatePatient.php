<?php

namespace App\Filament\Resources\Patients\Pages;

use App\Filament\Concerns\HasCroatianCreateTitle;
use App\Filament\Resources\Patients\PatientResource;
use Filament\Resources\Pages\CreateRecord;

class CreatePatient extends CreateRecord
{
    use HasCroatianCreateTitle;

    protected static string $resource = PatientResource::class;

    protected static bool $canCreateAnother = false;

    protected function getRedirectUrl(): string
    {
        return PatientResource::getUrl('view', ['record' => $this->getRecord()]);
    }
}
