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
                            ->label('Vrsta')
                            ->options(ExceptionType::class)
                            ->default(ExceptionType::Closed)
                            ->inline()
                            ->live()
                            ->required()
                            ->columnSpanFull(),
                        TextInput::make('reason')
                            ->label('Razlog')
                            ->placeholder('npr. Godišnji odmor, Edukacija, Božić')
                            ->required()
                            ->maxLength(255)
                            ->columnSpanFull(),
                        DatePicker::make('date_from')
                            ->label('Od datuma')
                            ->required()
                            ->live(onBlur: true),
                        DatePicker::make('date_until')
                            ->label('Do datuma (uključivo)')
                            ->helperText('Prazno = isti dan.')
                            ->afterOrEqual('date_from'),
                        TimePicker::make('time_from')
                            ->label('Od sata')
                            ->helperText(fn (Get $get) => $isExtraOpen($get) ? null : 'Prazno = cijeli dan.')
                            ->required($isExtraOpen)
                            ->requiredWith('time_until'),
                        TimePicker::make('time_until')
                            ->label('Do sata')
                            ->required($isExtraOpen)
                            ->requiredWith('time_from')
                            ->after('time_from'),
                        Select::make('user_id')
                            ->label('Korisnik')
                            ->relationship('user', 'name', fn (Builder $query) => $query->where('is_active', true))
                            ->placeholder('Svi korisnici')
                            ->searchable()
                            ->preload()
                            ->required($isExtraOpen),
                        Select::make('location_id')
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
