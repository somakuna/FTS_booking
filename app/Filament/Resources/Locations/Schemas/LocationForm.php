<?php

namespace App\Filament\Resources\Locations\Schemas;

use App\Filament\Schemas\OnlineBookingSection;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class LocationForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Osnovni podaci')
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')
                            ->label('Naziv')
                            ->required()
                            ->maxLength(255),
                        TextInput::make('slug')
                            ->label('Oznaka u URL-u')
                            ->helperText('Ostavite prazno za automatsku oznaku iz naziva.')
                            ->alphaDash()
                            ->maxLength(255)
                            ->unique(ignoreRecord: true),
                        TextInput::make('address')
                            ->label('Adresa')
                            ->maxLength(255),
                        TextInput::make('map_url')
                            ->label('Poveznica na kartu')
                            ->url()
                            ->maxLength(2048),
                        TextInput::make('phone')
                            ->label('Telefon')
                            ->tel()
                            ->maxLength(50),
                        TextInput::make('email')
                            ->label('Email')
                            ->email()
                            ->maxLength(255),
                    ]),
                Section::make('Upute za pacijente')
                    ->description('Prikazuju se u potvrdi termina i podsjetnicima.')
                    ->schema([
                        Textarea::make('arrival_instructions')
                            ->label('Kako doći')
                            ->rows(3),
                        Textarea::make('what_to_bring')
                            ->label('Što ponijeti')
                            ->rows(3),
                    ]),
                Section::make('Prikaz')
                    ->columns(3)
                    ->schema([
                        ColorPicker::make('color')
                            ->label('Boja')
                            ->required()
                            ->default('#0891b2'),
                        TextInput::make('sort')
                            ->label('Redoslijed')
                            ->integer()
                            ->minValue(0)
                            ->default(0),
                        Toggle::make('is_active')
                            ->label('Aktivna')
                            ->default(true)
                            ->inline(false),
                    ]),
                OnlineBookingSection::make('Kad je isključeno, ova lokacija se ne nudi na javnoj stranici. Postojeći termini ostaju.'),
            ]);
    }
}
