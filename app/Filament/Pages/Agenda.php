<?php

namespace App\Filament\Pages;

use App\Enums\AppointmentStatus;
use App\Filament\Actions\AppointmentActions;
use App\Filament\Resources\Appointments\AppointmentResource;
use App\Filament\Resources\Appointments\Tables\AppointmentsTable;
use App\Filament\Support\LocationBadge;
use App\Filament\Support\Tags;
use App\Models\Appointment;
use App\Models\Tag;
use App\Support\AppointmentFilters;
use App\Support\CroatianDate;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Agenda: appointments listed by day (docs/06-admin.md → Agenda), with a
 * print view at /admin/agenda/print carrying the same filters (ids and
 * dates only).
 */
class Agenda extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedListBullet;

    protected static string|UnitEnum|null $navigationGroup = 'Rad';

    protected static ?int $navigationSort = 35;

    protected static ?string $title = 'Agenda';

    protected static ?string $slug = 'agenda';

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    public function table(Table $table): Table
    {
        $tz = config('booking.timezone');

        return $table
            ->query(fn () => Appointment::query()->with(['patient', 'service', 'location', 'user', 'tags']))
            ->defaultSort('starts_at')
            ->defaultGroup(
                Group::make('day')
                    ->label('Dan')
                    ->getKeyFromRecordUsing(fn (Appointment $record) => $record->starts_at->setTimezone($tz)->toDateString())
                    ->getTitleFromRecordUsing(fn (Appointment $record) => self::dayTitle($record->starts_at->setTimezone($tz)))
                    ->orderQueryUsing(fn (Builder $query, string $direction) => $query->orderBy('starts_at', $direction))
                    ->titlePrefixedWithLabel(false),
            )
            ->groupingSettingsHidden()
            ->columns([
                TextColumn::make('time')
                    ->label('Vrijeme')
                    ->state(fn (Appointment $record) => $record->starts_at->setTimezone($tz)->format('H:i').'–'.$record->ends_at->setTimezone($tz)->format('H:i')),
                TextColumn::make('patient.full_name')
                    ->label('Pacijent')
                    ->description(fn (Appointment $record) => $record->patient?->phone),
                TextColumn::make('service.name')->label('Usluga'),
                TextColumn::make('location.name')->label('Lokacija')->badge()->color(fn (Appointment $record) => LocationBadge::color($record->location)),
                TextColumn::make('user.name')->label('Djelatnik'),
                TextColumn::make('status')->label('Status')->badge(),
                Tags::column(Tag::TYPE_APPOINTMENT),
            ])
            ->filters([
                Filter::make('period')
                    ->label('Razdoblje')
                    ->schema([
                        DatePicker::make('from')
                            ->label('Od')
                            ->default(fn () => CarbonImmutable::now($tz)->toDateString())
                            ->tip('Prvi dan agende. Primjer: današnji datum.'),
                        DatePicker::make('until')
                            ->label('Do')
                            ->default(fn () => CarbonImmutable::now($tz)->addDays(6)->toDateString())
                            ->tip('Zadnji dan, uključivo. Primjer: za jedan dan upiši isti datum kao "Od".'),
                    ])
                    ->columns(2)
                    ->columnSpanFull()
                    ->query(fn (Builder $query, array $data) => AppointmentsTable::applyPeriod($query, $data['from'] ?? null, $data['until'] ?? null)),
                SelectFilter::make('status')
                    ->label('Status')
                    ->multiple()
                    ->options(AppointmentStatus::class)
                    ->placeholder('Svi osim otkazanih i isteklih')
                    // Empty = shownByDefault(), as in the calendar.
                    ->query(fn (Builder $query, array $data) => $query->whereIn('status', filled($data['values'] ?? null)
                        ? $data['values']
                        : array_map(fn (AppointmentStatus $s) => $s->value, AppointmentStatus::shownByDefault()))),
                SelectFilter::make('location_id')->label('Lokacija')->multiple()->relationship('location', 'name'),
                SelectFilter::make('user_id')->label('Djelatnik')->multiple()->relationship('user', 'name'),
                SelectFilter::make('service_id')->label('Usluga')->multiple()->relationship('service', 'name'),
                Tags::filter(Tag::TYPE_APPOINTMENT),
            ])
            ->filtersFormColumns(2)
            ->recordUrl(fn (Appointment $record) => AppointmentResource::getUrl('view', ['record' => $record]))
            ->recordActions([AppointmentActions::group()])
            ->paginated([50, 100, 'all'])
            ->defaultPaginationPageOption(100)
            ->emptyStateHeading('Nema termina u odabranom razdoblju');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('print')
                ->label('Ispis')
                ->icon(Heroicon::OutlinedPrinter)
                ->color('gray')
                ->url(fn () => route('filament.admin.agenda.print', $this->printFilters()), shouldOpenInNewTab: true),
        ];
    }

    /**
     * Current table filters as AppointmentFilters keys (ids and dates only).
     *
     * @return array<string, mixed>
     */
    public function printFilters(): array
    {
        $state = $this->tableFilters ?? [];

        return AppointmentFilters::clean([
            'from' => $state['period']['from'] ?? null,
            'until' => $state['period']['until'] ?? null,
            'statuses' => $state['status']['values'] ?? [],
            'location_ids' => $state['location_id']['values'] ?? [],
            'user_ids' => $state['user_id']['values'] ?? [],
            'service_ids' => $state['service_id']['values'] ?? [],
            'tag_ids' => $state['tags']['values'] ?? [],
        ]);
    }

    public static function dayTitle(CarbonImmutable $day): string
    {
        return CroatianDate::dayAndDate($day);
    }
}
