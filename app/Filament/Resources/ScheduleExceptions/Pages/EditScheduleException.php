<?php

namespace App\Filament\Resources\ScheduleExceptions\Pages;

use App\Filament\Resources\ScheduleExceptions\Pages\Concerns\HandlesClosureConflicts;
use App\Filament\Resources\ScheduleExceptions\ScheduleExceptionResource;
use Filament\Actions\DeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Resources\Pages\EditRecord;

class EditScheduleException extends EditRecord
{
    use HandlesClosureConflicts;

    protected static string $resource = ScheduleExceptionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            $this->resolveConflictsAction(),
            DeleteAction::make(),
            RestoreAction::make(),
        ];
    }

    protected function afterSave(): void
    {
        $this->notifyClosureConflicts();
    }
}
