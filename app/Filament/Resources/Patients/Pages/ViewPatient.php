<?php

namespace App\Filament\Resources\Patients\Pages;

use App\Filament\Actions\PatientActions;
use App\Filament\Concerns\ShowsComments;
use App\Filament\Resources\Patients\PatientResource;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewPatient extends ViewRecord
{
    use ShowsComments;

    protected static string $resource = PatientResource::class;

    protected function getHeaderActions(): array
    {
        return [
            PatientActions::checkContact(),
            PatientActions::newAppointment(),
            EditAction::make(),
            PatientActions::merge(),
            PatientActions::export(),
            PatientActions::anonymize(),
        ];
    }
}
