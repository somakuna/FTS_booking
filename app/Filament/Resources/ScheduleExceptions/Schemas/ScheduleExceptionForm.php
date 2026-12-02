<?php

namespace App\Filament\Resources\ScheduleExceptions\Schemas;

use App\Enums\ExceptionType;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

class ScheduleExceptionForm
{
    public static function configure(Schema $schema): Schema
    {
        $isExtraOpen = fn (Get $get): bool => self::type($get) === ExceptionType::ExtraOpen;

        return $schema
            ->columns(1)
            ->components([
                Section::make()
                    ->columns(2)
                    ->schema([
                        ToggleButtons::make('type')
                            ->tip('Neradno zatvara vrijeme (godišnji, bolovanje); dodatno radno otvara vrijeme izvan rasporeda. Primjer: subota 09:00–12:00 kao dodatno radno.')
                            ->label('Vrsta')
                            ->options(ExceptionType::class)
                            ->default(ExceptionType::Closed)
                            ->inline()
                            ->live()
                            ->required()
                            ->columnSpanFull(),
                        TextInput::make('reason')
                            ->tip('Kratak razlog, vidljiv osoblju. Primjer: Godišnji odmor.')
                            ->label('Razlog')
                            ->placeholder('npr. Godišnji odmor, Edukacija, Božić')
                            ->required()
                            ->maxLength(255)
                            ->columnSpanFull(),
                        DatePicker::make('date_from')
                            ->tip('Prvi dan iznimke. Primjer: 01.08.2027.')
                            ->label('Od datuma')
                            ->required()
                            ->live(onBlur: true),
                        DatePicker::make('date_until')
                            ->tip('Zadnji dan, uključivo; prazno = samo jedan dan. Primjer: 15.08.2027.')
                            ->label('Do datuma (uključivo)')
                            ->helperText('Prazno = isti dan.')
                            ->afterOrEqual('date_from'),
                        TimePicker::make('time_from')
                            ->tip('Od kada u danu; prazno = cijeli dan. Primjer: 12:00 za slobodno poslijepodne.')
                            ->label('Od sata')
                            ->helperText(fn (Get $get) => $isExtraOpen($get) ? null : 'Prazno = cijeli dan.')
                            ->required($isExtraOpen)
                            ->requiredWith('time_until'),
                        TimePicker::make('time_until')
                            ->tip('Do kada u danu, 24-satno. Primjer: 16:00.')
                            ->label('Do sata')
                            ->required($isExtraOpen)
                            ->requiredWith('time_from')
                            ->after('time_from'),
                        Select::make('user_id')
                            ->tip('Na koga se odnosi; prazno = svi djelatnici. Primjer: samo Ana.')
                            ->label('Korisnik')
                            ->relationship('user', 'name', fn (Builder $query) => $query->where('is_active', true))
                            ->placeholder('Svi korisnici')
                            ->searchable()
                            ->preload()
                            ->required($isExtraOpen),
                        Select::make('location_id')
                            ->tip('Na koju lokaciju; prazno = sve lokacije. Primjer: Centar zatvoren zbog radova.')
                            ->label('Lokacija')
                            ->relationship('location', 'name', fn (Builder $query) => $query->orderBy('sort'))
                            ->placeholder('Sve lokacije')
                            ->preload()
                            ->required($isExtraOpen),
                    ]),
            ]);
    }

    private static function type(Get $get): ?ExceptionType
    {
        $type = $get('type');

        return $type instanceof ExceptionType ? $type : ExceptionType::tryFrom((string) $type);
    }
}
