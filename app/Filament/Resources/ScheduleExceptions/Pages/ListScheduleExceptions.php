<?php

namespace App\Filament\Resources\ScheduleExceptions\Pages;

use App\Actions\Schedules\SyncHolidays;
use App\Filament\Resources\ScheduleExceptions\ScheduleExceptionResource;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

class ListScheduleExceptions extends ListRecords
{
    protected static string $resource = ScheduleExceptionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            $this->importHolidaysAction(),
            CreateAction::make(),
        ];
    }

    protected function importHolidaysAction(): Action
    {
        $nextYear = CarbonImmutable::now(config('booking.timezone'))->year + 1;

        return Action::make('importHolidays')
            ->label('Uvezi blagdane za godinu')
            ->icon(Heroicon::OutlinedCalendarDays)
            ->color('gray')
            ->modalDescription('Dodaje državne blagdane kao neradne dane za sve korisnike i lokacije. Postojeće i ručno obrisane blagdane ne mijenja.')
            ->schema([
                TextInput::make('year')
                    ->label('Godina')
                    ->integer()
                    ->minValue(2000)
                    ->maxValue(2100)
                    ->default($nextYear)
                    ->required(),
            ])
            ->action(function (array $data, SyncHolidays $sync): void {
                $year = (int) $data['year'];
                $result = $sync($year);

                Notification::make()
                    ->success()
                    ->title("Blagdani {$year}: dodano {$result['created']}")
                    ->body("Već postoji: {$result['existing']}. Ručno obrisani (preskočeni): {$result['deleted']}. Provjerite popis prema Zakonu o blagdanima.")
                    ->send();
            });
    }
}
