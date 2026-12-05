<?php

namespace App\Filament\Resources\Locations\Schemas;

use App\Filament\Schemas\OnlineBookingSection;
use App\Support\HexColor;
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
                            ->tip('Naziv lokacije kako ga vide pacijenti i osoblje. Primjer: Savjetovalište Centar.')
                            ->label('Naziv')
                            ->required()
                            ->maxLength(255),
                        TextInput::make('slug')
                            ->tip('Dio adrese javne stranice za ovu lokaciju; prazno = automatski iz naziva. Primjer: centar.')
                            ->label('Oznaka u URL-u')
                            ->helperText('Ostavite prazno za automatsku oznaku iz naziva.')
                            ->alphaDash()
                            ->maxLength(255)
                            ->unique(ignoreRecord: true),
                        TextInput::make('address')
                            ->tip('Puna adresa, ide u potvrde i podsjetnike. Primjer: Ilica 1, 10000 Zagreb.')
                            ->label('Adresa')
                            ->maxLength(255),
                        TextInput::make('map_url')
                            ->tip('Poveznica na kartu (Google ili OpenStreetMap). Primjer: https://maps.app.goo.gl/…')
                            ->label('Poveznica na kartu')
                            ->url()
                            ->maxLength(2048),
                        TextInput::make('phone')
                            ->tip('Telefon lokacije za pacijente. Primjer: 01 234 5678.')
                            ->label('Telefon')
                            ->tel()
                            ->maxLength(50),
                        TextInput::make('email')
                            ->tip('Kontakt email lokacije, nije obavezan. Primjer: centar@ustanova.hr.')
                            ->label('Email')
                            ->email()
                            ->maxLength(255),
                    ]),
                Section::make('Upute za pacijente')
                    ->description('Prikazuju se u potvrdi termina i podsjetnicima.')
                    ->schema([
                        Textarea::make('arrival_instructions')
                            ->tip('Kako pronaći ulaz, parking, kat. Primjer: Ulaz iz dvorišta, 2. kat, zvono "Savjetovalište".')
                            ->label('Kako doći')
                            ->rows(3),
                        Textarea::make('what_to_bring')
                            ->tip('Što pacijent treba donijeti. Primjer: popis lijekova, nalazi, zdravstvena iskaznica.')
                            ->label('Što ponijeti')
                            ->rows(3),
                    ]),
                Section::make('Prikaz')
                    ->columns(3)
                    ->schema([
                        ColorPicker::make('color')
                            ->tip('Boja lokacije u pregledima. Primjer: tirkizna za Centar, narančasta za Dubravu.')
                            ->label('Boja')
                            ->required()
                            ->regex(HexColor::PATTERN)
                            ->default(HexColor::DEFAULT),
                        TextInput::make('sort')
                            ->tip('Manji broj je ranije na popisima. Primjer: 0 za glavnu lokaciju, 10 za ostale.')
                            ->label('Redoslijed')
                            ->integer()
                            ->minValue(0)
                            ->default(0),
                        Toggle::make('is_active')
                            ->tip('Neaktivna lokacija se ne nudi za nove termine; postojeći ostaju. Primjer: isključi za vrijeme renovacije.')
                            ->label('Aktivna')
                            ->default(true)
                            ->inline(false),
                    ]),
                OnlineBookingSection::make('Kad je isključeno, ova lokacija se ne nudi na javnoj stranici. Postojeći termini ostaju.'),
            ]);
    }
}
