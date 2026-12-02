<?php

namespace App\Filament\Resources\BookingFields\Pages;

use App\Filament\Resources\BookingFields\BookingFieldResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListBookingFields extends ListRecords
{
    protected static string $resource = BookingFieldResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
