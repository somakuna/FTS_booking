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
                    ->tip('Isključeno = pacijenti ovdje ne mogu sami rezervirati; osoblje i dalje upisuje termine. Primjer: isključi kad se raspored puni samo telefonom.')
                    ->label('Online naručivanje uključeno')
                    ->default(true)
                    ->columnSpanFull(),
                DatePicker::make('online_booking_paused_from')
                    ->tip('Prvi dan privremene pauze online naručivanja. Primjer: 01.08.2027.')
                    ->label('Pauza od')
                    ->requiredWith('online_booking_paused_until'),
                DatePicker::make('online_booking_paused_until')
                    ->tip('Zadnji dan pauze; nakon njega se online naručivanje samo vraća. Primjer: 31.08.2027.')
                    ->label('Pauza do (uključivo)')
                    ->helperText('Nakon ovog datuma pauza se sama ukida.')
                    ->requiredWith('online_booking_paused_from')
                    ->afterOrEqual('online_booking_paused_from'),
                Textarea::make('online_booking_message')
                    ->tip('Tekst koji pacijenti vide dok online naručivanje nije dostupno. Primjer: Tijekom kolovoza naručivanje samo na 01 234 5678.')
                    ->label('Poruka kad online naručivanje nije dostupno')
                    ->rows(2)
                    ->columnSpanFull(),
            ]);
    }
}
