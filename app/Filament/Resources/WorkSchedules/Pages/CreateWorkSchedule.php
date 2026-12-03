<?php

namespace App\Filament\Resources\WorkSchedules\Pages;

use App\Filament\Concerns\HasCroatianCreateTitle;
use App\Filament\Resources\WorkSchedules\WorkScheduleResource;
use Filament\Resources\Pages\CreateRecord;

class CreateWorkSchedule extends CreateRecord
{
    use HasCroatianCreateTitle;

    protected static string $resource = WorkScheduleResource::class;
}
