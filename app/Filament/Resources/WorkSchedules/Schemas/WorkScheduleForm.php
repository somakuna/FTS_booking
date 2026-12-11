<?php

namespace App\Filament\Resources\WorkSchedules\Schemas;

use App\Enums\Weekday;
use App\Filament\Forms\TimeSelect;
use App\Models\WorkSchedule;
use Closure;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

class WorkScheduleForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Radno vrijeme')
                    ->description('Lokalno vrijeme (Hrvatska). Isti korisnik ne može imati preklapajuće intervale istog dana, ni na različitim lokacijama.')
                    ->columns(2)
                    ->schema([
                        Select::make('user_id')
                            ->tip('Čiji je ovo raspored. Primjer: Ana.')
                            ->label('Korisnik')
                            ->relationship('user', 'name', fn (Builder $query) => $query->where('is_active', true))
                            ->searchable()
                            ->preload()
                            ->required(),
                        Select::make('location_id')
                            ->tip('Gdje djelatnik radi u to vrijeme. Primjer: Centar.')
                            ->label('Lokacija')
                            ->relationship('location', 'name', fn (Builder $query) => $query->orderBy('sort'))
                            ->preload()
                            ->required(),
                        Select::make('weekday')
                            ->tip('Dan u tjednu na koji raspored vrijedi; za više dana dodaj više unosa. Primjer: ponedjeljak.')
                            ->label('Dan u tjednu')
                            ->options(Weekday::class)
                            ->required()
                            ->columnSpanFull(),
                        TimeSelect::make('starts_at', step: 15)
                            ->tip('Početak radnog vremena, 24-satno. Primjer: 08:00.')
                            ->label('Od')
                            ->required(),
                        TimeSelect::make('ends_at', step: 15)
                            ->tip('Kraj radnog vremena; zadnji termin mora završiti do tada. Primjer: 14:00.')
                            ->label('Do')
                            ->required()
                            ->after('starts_at')
                            ->rule(self::noOverlapRule()),
                        DatePicker::make('valid_from')
                            ->tip('Od kojeg datuma raspored vrijedi; prazno = odmah. Primjer: 01.01.2027. za novi raspored u novoj godini.')
                            ->label('Vrijedi od')
                            ->helperText('Prazno = bez ograničenja.'),
                        DatePicker::make('valid_until')
                            ->tip('Do kojeg datuma vrijedi, uključivo; prazno = dok se ne promijeni. Primjer: 30.06.2027. za ljetni raspored.')
                            ->label('Vrijedi do (uključivo)')
                            ->helperText('Prazno = bez ograničenja.')
                            ->afterOrEqual('valid_from'),
                    ]),
            ]);
    }

    /**
     * docs/03-model-podataka.md → work_schedules validation.
     */
    public static function noOverlapRule(): Closure
    {
        return fn (Get $get, ?WorkSchedule $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get, $record): void {
            if (blank($get('user_id')) || blank($get('weekday')) || blank($get('starts_at')) || blank($value)) {
                return;
            }

            $weekday = $get('weekday');

            $overlap = WorkSchedule::findOverlap(
                userId: (int) $get('user_id'),
                weekday: $weekday instanceof Weekday ? $weekday : (int) $weekday,
                startsAt: (string) $get('starts_at'),
                endsAt: (string) $value,
                validFrom: $get('valid_from'),
                validUntil: $get('valid_until'),
                ignoreId: $record?->getKey(),
            );

            if ($overlap) {
                $fail(sprintf(
                    'Preklapa se s postojećim rasporedom: %s %s–%s, %s.',
                    $overlap->weekday->getLabel(),
                    substr($overlap->starts_at, 0, 5),
                    substr($overlap->ends_at, 0, 5),
                    $overlap->location?->name ?? '?',
                ));
            }
        };
    }
}
