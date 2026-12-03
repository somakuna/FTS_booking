<?php

namespace App\Filament\Resources\WorkSchedules\Pages;

use App\Filament\Resources\WorkSchedules\WorkScheduleResource;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

class ListWorkSchedules extends ListRecords
{
    protected static string $resource = WorkScheduleResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('weekly')
                ->label('Uredi tjedni raspored')
                ->icon(Heroicon::OutlinedCalendarDays)
                ->url(WorkScheduleResource::getUrl('weekly')),
            CreateAction::make()
                ->label('Pojedinačni unos')
                ->color('gray'),
        ];
    }
}
