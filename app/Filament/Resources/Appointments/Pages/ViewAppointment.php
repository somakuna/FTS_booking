<?php

namespace App\Filament\Resources\Appointments\Pages;

use App\Filament\Actions\AppointmentActions;
use App\Filament\Concerns\ShowsComments;
use App\Filament\Resources\Appointments\AppointmentResource;
use Filament\Resources\Pages\ViewRecord;

class ViewAppointment extends ViewRecord
{
    use ShowsComments;

    protected static string $resource = AppointmentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            AppointmentActions::verify(),
            AppointmentActions::confirm(),
            AppointmentActions::arrived(),
            AppointmentActions::completed(),
            AppointmentActions::noShow(),
            AppointmentActions::undoVisit(),
            AppointmentActions::move(),
            AppointmentActions::changeEnd(),
            AppointmentActions::changeUser(),
            AppointmentActions::cancel(),
            AppointmentActions::restore(),
            AppointmentActions::followup(),
            AppointmentActions::sendMail(),
            AppointmentActions::tags(),
        ];
    }
}
