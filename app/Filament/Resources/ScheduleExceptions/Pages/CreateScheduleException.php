<?php

namespace App\Filament\Resources\ScheduleExceptions\Pages;

use App\Filament\Concerns\HasCroatianCreateTitle;
use App\Filament\Resources\ScheduleExceptions\ScheduleExceptionResource;
use Filament\Resources\Pages\CreateRecord;

class CreateScheduleException extends CreateRecord
{
    use HasCroatianCreateTitle;

    protected static string $resource = ScheduleExceptionResource::class;
}
