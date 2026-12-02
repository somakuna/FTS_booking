<?php

namespace App\Filament\Resources\BookingFields\Pages;

use App\Filament\Resources\BookingFields\BookingFieldResource;
use Filament\Actions\DeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Resources\Pages\EditRecord;

class EditBookingField extends EditRecord
{
    protected static string $resource = BookingFieldResource::class;

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make(), RestoreAction::make()];
    }
}
