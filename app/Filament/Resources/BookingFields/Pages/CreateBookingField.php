<?php

namespace App\Filament\Resources\BookingFields\Pages;

use App\Filament\Concerns\HasCroatianCreateTitle;
use App\Filament\Resources\BookingFields\BookingFieldResource;
use Filament\Resources\Pages\CreateRecord;

class CreateBookingField extends CreateRecord
{
    use HasCroatianCreateTitle;

    protected static string $resource = BookingFieldResource::class;
}
