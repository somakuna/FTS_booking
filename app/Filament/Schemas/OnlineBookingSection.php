<?php

namespace App\Filament\Schemas;

use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;

/**
 * The online booking switch (enabled + pause + message), shared by
 * users, locations and the global settings (docs/04-dostupnost.md).
 */
class OnlineBookingSection
{
    public static function make(string $description): Section
    {
        return Section::make('Online naručivanje')
            ->description($description)
            ->columns(2)
            ->schema([
                Toggle::make('online_booking_enabled')
                    ->label('Online naručivanje uključeno')
                    ->default(true)
                    ->columnSpanFull(),
                DatePicker::make('online_booking_paused_from')
                    ->label('Pauza od')
                    ->requiredWith('online_booking_paused_until'),
                DatePicker::make('online_booking_paused_until')
                    ->label('Pauza do (uključivo)')
                    ->helperText('Nakon ovog datuma pauza se sama ukida.')
                    ->requiredWith('online_booking_paused_from')
                    ->afterOrEqual('online_booking_paused_from'),
                Textarea::make('online_booking_message')
                    ->label('Poruka kad online naručivanje nije dostupno')
                    ->rows(2)
                    ->columnSpanFull(),
            ]);
    }
}
