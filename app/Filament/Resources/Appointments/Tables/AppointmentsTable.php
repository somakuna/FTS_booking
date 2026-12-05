<?php

namespace App\Filament\Resources\Appointments\Tables;

use App\Enums\AppointmentSource;
use App\Enums\AppointmentStatus;
use App\Enums\ExceptionType;
use App\Filament\Actions\AppointmentActions;
use App\Filament\Support\LocationBadge;
use App\Filament\Support\Tags;
use App\Models\Appointment;
use App\Models\ScheduleException;
use App\Models\Tag;
use App\Services\Availability\ClosureConflicts;
use App\Services\Patients\PatientSearch;
use Carbon\CarbonImmutable;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Column;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\BaseFilter;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class AppointmentsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('starts_at')
            ->searchable()
            ->searchPlaceholder('Pacijent: ime, telefon, email…')
            // Patient data is encrypted: search goes through PatientSearch (CLAUDE.md rule 6).
            ->searchUsing(fn (Builder $query, string $search) => $query->whereIn(
                'patient_id',
                app(PatientSearch::class)->ids($search, 500),
            ))
            ->columns(self::columns())
            ->filters(self::filters())
            ->filtersFormColumns(2)
            ->recordActions([
                ViewAction::make()->iconButton(),
                AppointmentActions::group(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    AppointmentActions::bulkStatus(),
                    AppointmentActions::bulkChangeUser(),
                    AppointmentActions::bulkCancel(),
                    AppointmentActions::bulkTag(),
                ]),
            ]);
    }

    /**
     * @return list<Column>
     */
    public static function columns(bool $withPatient = true): array
    {
        return array_values(array_filter([
            TextColumn::make('starts_at')
                ->label('Termin')
                ->dateTime('d.m.Y. H:i')
                ->sortable(),
            $withPatient ? TextColumn::make('patient.full_name')
                ->label('Pacijent')
                ->description(fn (Appointment $record) => $record->patient?->phone) : null,
            TextColumn::make('service.name')
                ->label('Usluga')
                ->sortable(),
            TextColumn::make('location.name')
                ->label('Lokacija')
                ->badge()
                ->color(fn (Appointment $record) => LocationBadge::color($record->location))
                ->toggleable(),
            TextColumn::make('user.name')
                ->label('Djelatnik')
                ->sortable(),
            TextColumn::make('status')
                ->label('Status')
                ->badge(),
            TextColumn::make('source')
                ->label('Izvor')
                ->badge()
                ->color('gray')
                ->toggleable(isToggledHiddenByDefault: true),
            Tags::column(Tag::TYPE_APPOINTMENT)->toggleable(),
            IconColumn::make('outside_policy')
                ->label('Izvan pravila')
                ->boolean()
                ->trueIcon(Heroicon::OutlinedExclamationTriangle)
                ->trueColor('warning')
                ->falseIcon(null)
                ->toggleable(),
        ]));
    }

    /**
     * @return list<BaseFilter>
     */
    public static function filters(): array
    {
        return [
            Filter::make('period')
                ->label('Razdoblje')
                ->schema([
                    DatePicker::make('from')
                        ->tip('Prvi dan; zadano je danas. Primjer: obriši za sve prošle termine.')
                        ->label('Od')
                        ->default(fn () => CarbonImmutable::now(config('booking.timezone'))->toDateString()),
                    DatePicker::make('until')->label('Do')
                        ->tip('Zadnji dan, uključivo; prazno = bez kraja. Primjer: 31.03.2027.'),
                ])
                ->columns(2)
                ->columnSpanFull()
                ->query(fn (Builder $query, array $data) => self::applyPeriod($query, $data['from'] ?? null, $data['until'] ?? null))
                ->indicateUsing(function (array $data) {
                    $format = fn (string $d) => CarbonImmutable::parse($d)->format('d.m.Y.');

                    return array_values(array_filter([
                        filled($data['from'] ?? null) ? 'Od '.$format($data['from']) : null,
                        filled($data['until'] ?? null) ? 'Do '.$format($data['until']) : null,
                    ]));
                }),
            SelectFilter::make('status')
                ->label('Status')
                ->multiple()
                ->options(AppointmentStatus::class),
            SelectFilter::make('location_id')
                ->label('Lokacija')
                ->multiple()
                ->relationship('location', 'name'),
            SelectFilter::make('user_id')
                ->label('Djelatnik')
                ->multiple()
                ->relationship('user', 'name'),
            SelectFilter::make('service_id')
                ->label('Usluga')
                ->multiple()
                ->relationship('service', 'name'),
            SelectFilter::make('source')
                ->label('Izvor')
                ->options(AppointmentSource::class),
            Tags::filter(Tag::TYPE_APPOINTMENT),
            TernaryFilter::make('outside_policy')
                ->label('Izvan pravila'),
            // "Riješi termine" from a closure (sick leave) opens the list with this filter.
            Filter::make('closure')
                ->schema([
                    Select::make('exception')
                        ->tip('Termini koji još dolaze, a padaju u odabrano neradno vrijeme. Primjer: bolovanje Ane od 12.12.')
                        ->label('U neradnom vremenu (zatvaranje)')
                        ->options(fn () => ScheduleException::query()
                            ->with(['user', 'location'])
                            ->where('type', ExceptionType::Closed->value)
                            ->where('date_until', '>=', CarbonImmutable::now(config('booking.timezone'))->toDateString())
                            ->orderBy('date_from')
                            ->limit(200)
                            ->get()
                            ->mapWithKeys(fn (ScheduleException $e) => [$e->id => ClosureConflicts::label($e)]))
                        ->searchable(),
                ])
                ->columnSpanFull()
                ->query(fn (Builder $query, array $data) => $query->when(
                    filled($data['exception'] ?? null),
                    fn (Builder $q) => $q->whereKey(($e = ScheduleException::query()->find($data['exception']))
                        ? app(ClosureConflicts::class)->forException($e)->modelKeys()
                        : []),
                ))
                ->indicateUsing(fn (array $data) => filled($data['exception'] ?? null) && ($e = ScheduleException::query()->with(['user', 'location'])->find($data['exception']))
                    ? 'Zatvaranje: '.ClosureConflicts::label($e)
                    : null),
        ];
    }

    /**
     * Local (Europe/Zagreb) calendar dates → UTC range.
     *
     * @param  Builder<Appointment>  $query
     * @return Builder<Appointment>
     */
    public static function applyPeriod(Builder $query, ?string $from, ?string $until): Builder
    {
        $tz = config('booking.timezone');

        return $query
            ->when($from, fn (Builder $q) => $q->where('starts_at', '>=', CarbonImmutable::parse($from, $tz)->startOfDay()->utc()->format('Y-m-d H:i:s')))
            ->when($until, fn (Builder $q) => $q->where('starts_at', '<', CarbonImmutable::parse($until, $tz)->startOfDay()->addDay()->utc()->format('Y-m-d H:i:s')));
    }
}
