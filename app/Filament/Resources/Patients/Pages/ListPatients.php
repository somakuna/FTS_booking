<?php

namespace App\Filament\Resources\Patients\Pages;

use App\Filament\Resources\Patients\PatientResource;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

class ListPatients extends ListRecords
{
    protected static string $resource = PatientResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('duplicates')
                ->label('Mogući duplikati')
                ->icon(Heroicon::OutlinedDocumentDuplicate)
                ->color('gray')
                ->url(PatientResource::getUrl('duplicates')),
            CreateAction::make()->label('Novi pacijent'),
        ];
    }
}
