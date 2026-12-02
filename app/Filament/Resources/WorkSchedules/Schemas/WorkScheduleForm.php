<?php

namespace App\Filament\Resources\WorkSchedules\Schemas;

use App\Enums\Weekday;
use App\Models\WorkSchedule;
use Closure;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TimePicker;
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
                            ->label('Korisnik')
                            ->relationship('user', 'name', fn (Builder $query) => $query->where('is_active', true))
                            ->searchable()
                            ->preload()
                            ->required(),
                        Select::make('location_id')
                            ->label('Lokacija')
                            ->relationship('location', 'name', fn (Builder $query) => $query->orderBy('sort'))
                            ->preload()
                            ->required(),
                        Select::make('weekday')
                            ->label('Dan u tjednu')
                            ->options(Weekday::class)
                            ->required()
                            ->columnSpanFull(),
                        TimePicker::make('starts_at')
                            ->label('Od')
                            ->required(),
                        TimePicker::make('ends_at')
                            ->label('Do')
                            ->required()
                            ->after('starts_at')
                            ->rule(self::noOverlapRule()),
                        DatePicker::make('valid_from')
                            ->label('Vrijedi od')
                            ->helperText('Prazno = bez ograničenja.'),
                        DatePicker::make('valid_until')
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
