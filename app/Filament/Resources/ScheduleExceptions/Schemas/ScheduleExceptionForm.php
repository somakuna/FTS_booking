<?php

namespace App\Filament\Resources\ScheduleExceptions\Schemas;

use App\Enums\ExceptionType;
use App\Filament\Forms\TimeSelect;
use App\Models\Appointment;
use App\Models\User;
use App\Services\Availability\ClosureConflicts;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\HtmlString;

class ScheduleExceptionForm
{
    /** Conflicts listed in the form at most; the rest as "… i još N". */
    public const SHOWN = 10;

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
                            ->afterOrEqual('date_from')
                            ->live(onBlur: true),
                        TimeSelect::make('time_from', step: 15)
                            ->tip('Od kada u danu; prazno = cijeli dan. Primjer: 12:00 za slobodno poslijepodne.')
                            ->label('Od sata')
                            ->helperText(fn (Get $get) => $isExtraOpen($get) ? null : 'Prazno = cijeli dan.')
                            ->required($isExtraOpen)
                            ->requiredWith('time_until')
                            ->live(onBlur: true),
                        TimeSelect::make('time_until', step: 15)
                            ->tip('Do kada u danu, 24-satno. Primjer: 16:00.')
                            ->label('Do sata')
                            ->required($isExtraOpen)
                            ->requiredWith('time_from')
                            ->after('time_from')
                            ->live(onBlur: true),
                        // New exception: several people at once, one exception each
                        // (user request 14.12.2026.: all but one on holiday).
                        Select::make('user_ids')
                            ->tip('Na koga se odnosi; može ih biti više (za svakoga se sprema zasebna iznimka); prazno = svi djelatnici. Primjer: Ana i Marko na godišnjem, a Petra radi.')
                            ->label('Korisnici')
                            ->multiple()
                            ->options(fn () => User::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id'))
                            ->placeholder('Svi korisnici')
                            ->searchable()
                            ->live()
                            ->required($isExtraOpen)
                            ->visibleOn('create'),
                        Select::make('user_id')
                            ->tip('Na koga se odnosi; prazno = svi djelatnici. Primjer: samo Ana.')
                            ->label('Korisnik')
                            ->relationship('user', 'name', fn (Builder $query) => $query->where('is_active', true))
                            ->placeholder('Svi korisnici')
                            ->searchable()
                            ->preload()
                            ->live()
                            ->required($isExtraOpen)
                            ->hiddenOn('create'),
                        Select::make('location_id')
                            ->tip('Na koju lokaciju; prazno = sve lokacije. Primjer: Centar zatvoren zbog radova.')
                            ->label('Lokacija')
                            ->relationship('location', 'name', fn (Builder $query) => $query->orderBy('sort'))
                            ->placeholder('Sve lokacije')
                            ->preload()
                            ->live()
                            ->required($isExtraOpen),
                    ]),
                // One lookup per render: the callout is built only when there are conflicts.
                Group::make(fn (Get $get) => self::conflictsCallout($get)),
            ]);
    }

    /**
     * Appointments still to come in the time being closed (user request
     * 05.12.2026.): shown before saving, solved afterwards via "Riješi termine".
     *
     * @return Collection<int, Appointment>
     */
    /**
     * @return list<Callout>
     */
    private static function conflictsCallout(Get $get): array
    {
        if (self::type($get) !== ExceptionType::Closed) {
            return [];
        }

        $conflicts = self::conflicts($get);

        return $conflicts->isEmpty() ? [] : [
            Callout::make(self::conflictsTitle($conflicts))
                ->warning()
                ->description(self::conflictsText($conflicts)),
        ];
    }

    public static function conflicts(Get $get): Collection
    {
        return app(ClosureConflicts::class)->find([
            'date_from' => $get('date_from'),
            'date_until' => $get('date_until'),
            'time_from' => $get('time_from'),
            'time_until' => $get('time_until'),
            'user_id' => filled($get('user_ids')) ? $get('user_ids') : $get('user_id'),
            'location_id' => $get('location_id'),
        ]);
    }

    /**
     * @param  Collection<int, Appointment>  $conflicts
     */
    public static function conflictsTitle(Collection $conflicts): string
    {
        return 'Termini u tom razdoblju: '.$conflicts->count().' (ne mijenjaju se sami)';
    }

    /**
     * @param  Collection<int, Appointment>  $conflicts
     */
    public static function conflictsText(Collection $conflicts): HtmlString
    {
        $lines = $conflicts->take(self::SHOWN)->load(['patient', 'user', 'location'])->map(fn (Appointment $a) => e(ClosureConflicts::describe($a)));

        if ($conflicts->count() > self::SHOWN) {
            $lines->push('… i još '.($conflicts->count() - self::SHOWN));
        }

        $lines->push('<br>Nakon spremanja klikni "Riješi termine": prebaci ih na drugog djelatnika, premjesti ili otkaži (uz mail pacijentu).');

        return new HtmlString($lines->implode('<br>'));
    }

    private static function type(Get $get): ?ExceptionType
    {
        $type = $get('type');

        return $type instanceof ExceptionType ? $type : ExceptionType::tryFrom((string) $type);
    }
}
