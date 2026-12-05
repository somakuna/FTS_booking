<?php

namespace App\Filament\Resources\ScheduleExceptions\Pages;

use App\Filament\Concerns\HasCroatianCreateTitle;
use App\Filament\Resources\ScheduleExceptions\Pages\Concerns\HandlesClosureConflicts;
use App\Filament\Resources\ScheduleExceptions\ScheduleExceptionResource;
use Filament\Resources\Pages\CreateRecord;

class CreateScheduleException extends CreateRecord
{
    use HandlesClosureConflicts;
    use HasCroatianCreateTitle;

    protected static string $resource = ScheduleExceptionResource::class;

    protected function afterCreate(): void
    {
        $this->notifyClosureConflicts();
    }
}
