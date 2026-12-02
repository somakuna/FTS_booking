<?php

namespace App\Filament\Resources\Services\Schemas;

use App\Settings\BookingSettings;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

class ServiceForm
{
    /** Slot grid options in minutes (slots are aligned from midnight). */
    public const SLOT_STEPS = [5 => '5 min', 10 => '10 min', 15 => '15 min', 20 => '20 min', 30 => '30 min', 60 => '60 min'];

    public static function configure(Schema $schema): Schema
    {
        $global = app(BookingSettings::class);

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
                        Textarea::make('description')
                            ->label('Opis')
                            ->helperText('Vidljivo pacijentima na javnoj stranici.')
                            ->rows(3)
                            ->columnSpanFull(),
                        Textarea::make('patient_instructions')
                            ->label('Upute pacijentu')
                            ->helperText('Šalju se u mailovima (varijabla {upute_usluge}).')
                            ->rows(3)
                            ->columnSpanFull(),
                    ]),
                Section::make('Trajanje')
                    ->columns(4)
                    ->schema([
                        TextInput::make('duration_minutes')
                            ->label('Trajanje')
                            ->suffix('min')
                            ->required()
                            ->integer()
                            ->minValue(5)
                            ->maxValue(480)
                            ->default(30),
                        TextInput::make('buffer_before_minutes')
                            ->label('Pauza prije')
                            ->suffix('min')
                            ->required()
                            ->integer()
                            ->minValue(0)
                            ->maxValue(240)
                            ->default(0),
                        TextInput::make('buffer_after_minutes')
                            ->label('Pauza poslije')
                            ->suffix('min')
                            ->required()
                            ->integer()
                            ->minValue(0)
                            ->maxValue(240)
                            ->default(0),
                        TextInput::make('followup_after_days')
                            ->label('Kontrola nakon')
                            ->suffix('dana')
                            ->helperText('Prijedlog datuma za "Zakaži kontrolu".')
                            ->integer()
                            ->minValue(1)
                            ->maxValue(3650),
                    ]),
                Section::make('Pravila rezerviranja')
                    ->description('Prazno = globalna postavka (prikazana sivo). Pravila vrijede samo za javno naručivanje.')
                    ->columns(4)
                    ->schema([
                        Select::make('slot_step_minutes')
                            ->label('Korak termina')
                            ->options(self::SLOT_STEPS)
                            ->placeholder("Globalno ({$global->slot_step_minutes} min)"),
                        TextInput::make('min_booking_notice_hours')
                            ->label('Najava za rezervaciju')
                            ->suffix('h')
                            ->placeholder((string) $global->min_booking_notice_hours)
                            ->integer()
                            ->minValue(0)
                            ->maxValue(8760),
                        TextInput::make('min_cancel_notice_hours')
                            ->label('Najava za otkazivanje')
                            ->suffix('h')
                            ->placeholder((string) $global->min_cancel_notice_hours)
                            ->integer()
                            ->minValue(0)
                            ->maxValue(8760),
                        TextInput::make('max_booking_days')
                            ->label('Najviše unaprijed')
                            ->suffix('dana')
                            ->placeholder((string) $global->max_booking_days)
                            ->integer()
                            ->minValue(1)
                            ->maxValue(730),
                    ]),
                Section::make('Tko i gdje')
                    ->columns(2)
                    ->schema([
                        CheckboxList::make('locations')
                            ->label('Lokacije')
                            ->relationship('locations', 'name', fn (Builder $query) => $query->orderBy('sort'))
                            ->bulkToggleable(),
                        CheckboxList::make('users')
                            ->label('Osoblje')
                            ->relationship('users', 'name', fn (Builder $query) => $query->where('is_active', true)->orderBy('name'))
                            ->bulkToggleable(),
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
            ]);
    }
}
