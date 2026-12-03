<?php

namespace App\Filament\Resources\WorkSchedules\Pages;

use App\Actions\Schedules\SaveWeeklySchedule;
use App\Enums\Weekday;
use App\Filament\Resources\WorkSchedules\WorkScheduleResource;
use App\Models\Location;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;

/**
 * Whole week of one user at once (docs/06-admin.md → Raspored): the seven
 * days one below the other in one card, each with its own hours (several intervals per
 * day for split shifts or two locations). Saving replaces the rows of the
 * chosen validity period (SaveWeeklySchedule).
 *
 * @property-read Schema $form
 */
class WeeklySchedule extends Page
{
    public const NEW_PERIOD = 'new';

    protected static string $resource = WorkScheduleResource::class;

    protected static ?string $title = 'Tjedni raspored';

    #[Url(as: 'user')]
    public ?int $prefillUser = null;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public function mount(): void
    {
        $user = $this->prefillUser ?: User::query()->where('is_active', true)->orderBy('name')->value('id');

        $this->form->fill(['user_id' => $user, ...self::stateFor($user)]);
    }

    public function form(Schema $schema): Schema
    {
        $locations = Location::query()->orderBy('sort')->pluck('name', 'id')->all();

        return $schema
            ->statePath('data')
            ->columns(1)
            ->components([
                Section::make()
                    ->columns(2)
                    ->schema([
                        Select::make('user_id')
                            ->tip('Čiji raspored uređujete. Primjer: Ana.')
                            ->label('Djelatnik')
                            ->options(fn () => User::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id'))
                            ->searchable()
                            ->required()
                            ->live()
                            ->afterStateUpdated(fn (Set $set, ?int $state) => self::load($set, $state)),
                        Select::make('period')
                            ->tip('Raspored koji vrijedi u određenom razdoblju. "Novi period" za npr. ljetni raspored ili novi raspored od 01.01.2027.')
                            ->label('Period')
                            ->options(fn (Get $get) => self::periodOptions($get('user_id')))
                            ->selectablePlaceholder(false)
                            ->required()
                            ->live()
                            ->afterStateUpdated(fn (Set $set, Get $get, ?string $state) => self::load($set, $get('user_id'), $state)),
                        DatePicker::make('valid_from')
                            ->tip('Od kojeg datuma ovaj raspored vrijedi; prazno = bez ograničenja. Primjer: 01.07.2027.')
                            ->label('Vrijedi od')
                            ->live(),
                        DatePicker::make('valid_until')
                            ->tip('Do kojeg datuma vrijedi, uključivo; prazno = dok se ne promijeni. Primjer: 31.08.2027.')
                            ->label('Vrijedi do (uključivo)')
                            ->afterOrEqual('valid_from'),
                        Toggle::make('end_previous')
                            ->tip('Dosadašnji raspored bez kraja završava dan prije početka novog. Primjer: novi raspored od 01.01.2027. → stari vrijedi do 31.12.2026.')
                            ->label('Završi dosadašnji raspored dan prije')
                            ->visible(fn (Get $get) => $get('period') === self::NEW_PERIOD && filled($get('valid_from')))
                            ->columnSpanFull(),
                    ]),
                self::weekSection($locations),
            ]);
    }

    /**
     * All seven days in one card, one row per day: name on the left, its
     * intervals on the right.
     *
     * @param  array<int, string>  $locations
     */
    private static function weekSection(array $locations): Section
    {
        return Section::make('Radno vrijeme po danima')
            ->description('Prazan dan = ne radi. Više vremena u danu za podijeljeno radno vrijeme ili dvije lokacije.')
            ->compact()
            ->headerActions([
                Action::make('copyMonday')
                    ->label('Kopiraj ponedjeljak na Uto–Pet')
                    ->tooltip('Utorak–petak dobivaju isto radno vrijeme kao ponedjeljak (dosadašnje vrijeme tih dana se zamjenjuje).')
                    ->icon('heroicon-o-document-duplicate')
                    ->link()
                    ->action(fn (self $livewire) => $livewire->copyDay(Weekday::Monday, [Weekday::Tuesday, Weekday::Wednesday, Weekday::Thursday, Weekday::Friday])),
            ])
            ->schema(array_map(fn (Weekday $day) => Grid::make(['default' => 1, 'md' => 6])
                ->schema([
                    Text::make($day->getLabel())
                        ->weight(FontWeight::SemiBold)
                        ->columnSpan(['md' => 1]),
                    self::dayRepeater($day, $locations)
                        ->columnSpan(['md' => 5]),
                ]), Weekday::cases()));
    }

    /**
     * @param  array<int, string>  $locations
     */
    private static function dayRepeater(Weekday $day, array $locations): Repeater
    {
        return Repeater::make("days.{$day->value}")
            ->tip('Radno vrijeme tog dana; prazno = ne radi. Primjer: 08:00–12:00 Centar i 15:00–19:00 Trnje.')
            ->hiddenLabel()
            ->extraAttributes(['class' => 'fts-week-day'])
            ->table([
                TableColumn::make('Lokacija')->hiddenHeaderLabel(),
                TableColumn::make('Od')->hiddenHeaderLabel(),
                TableColumn::make('Do')->hiddenHeaderLabel(),
            ])
            ->schema([
                Select::make('location_id')
                    ->tip('Gdje djelatnik radi u to vrijeme. Primjer: Centar.')
                    ->label('Lokacija')
                    ->placeholder('Lokacija')
                    ->options($locations)
                    ->required(),
                TimePicker::make('starts_at')
                    ->tip('Početak, 24-satno. Primjer: 08:00.')
                    ->label('Od')
                    ->placeholder('Od')
                    ->seconds(false)
                    ->required(),
                TimePicker::make('ends_at')
                    ->tip('Kraj; zadnji termin mora završiti do tada. Primjer: 14:00.')
                    ->label('Do')
                    ->placeholder('Do')
                    ->seconds(false)
                    ->required()
                    ->after('starts_at'),
            ])
            ->defaultItems(0)
            ->reorderable(false)
            ->addActionLabel('Dodaj vrijeme')
            ->addActionAlignment('start');
    }

    /**
     * @param  list<Weekday>  $to
     */
    public function copyDay(Weekday $from, array $to): void
    {
        $intervals = array_values($this->data['days'][$from->value] ?? []);

        foreach ($to as $day) {
            $this->data['days'][$day->value] = collect($intervals)
                ->mapWithKeys(fn (array $interval) => [(string) Str::uuid() => $interval])
                ->all();
        }
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('save')
                ->footer([
                    Actions::make([
                        Action::make('save')
                            ->label('Spremi raspored')
                            ->submit('save')
                            ->keyBindings(['mod+s']),
                        Action::make('list')
                            ->label('Popis unosa')
                            ->color('gray')
                            ->url(WorkScheduleResource::getUrl('index')),
                    ]),
                ]),
        ]);
    }

    public function save(SaveWeeklySchedule $saveWeeklySchedule): void
    {
        $state = $this->form->getState();
        $user = User::query()->findOrFail($state['user_id']);
        $isNew = $state['period'] === self::NEW_PERIOD;

        $rows = [];

        foreach ($state['days'] ?? [] as $weekday => $intervals) {
            foreach ($intervals ?? [] as $interval) {
                $rows[] = ['weekdays' => [(int) $weekday], ...$interval];
            }
        }

        try {
            $count = $saveWeeklySchedule(
                user: $user,
                rows: $rows,
                validFrom: $state['valid_from'] ?? null,
                validUntil: $state['valid_until'] ?? null,
                replacing: $isNew ? null : SaveWeeklySchedule::parsePeriodKey($state['period']),
                endPrevious: $isNew && (bool) ($state['end_previous'] ?? false),
            );
        } catch (ValidationException $e) {
            $message = collect($e->errors())->flatten()->first();

            Notification::make()->danger()->title('Raspored nije spremljen')->body($message)->persistent()->send();
            $this->addError('data.days', $message);

            return;
        }

        $key = SaveWeeklySchedule::periodKey($state['valid_from'] ?? null, $state['valid_until'] ?? null);
        $this->form->fill(['user_id' => $user->id, ...self::stateFor($user->id, $count > 0 ? $key : null)]);

        Notification::make()
            ->success()
            ->title($count > 0 ? 'Raspored je spremljen.' : 'Raspored za taj period je obrisan.')
            ->send();
    }

    /**
     * @return array<string, string>
     */
    private static function periodOptions(?int $userId): array
    {
        return ($userId ? SaveWeeklySchedule::periods($userId) : []) + [self::NEW_PERIOD => '+ Novi period'];
    }

    /**
     * Form state for a user and period; without a period the one valid
     * today (else the newest, else a new one).
     *
     * @return array<string, mixed>
     */
    private static function stateFor(?int $userId, ?string $period = null): array
    {
        $periods = $userId ? SaveWeeklySchedule::periods($userId) : [];

        if ($period === null || ($period !== self::NEW_PERIOD && ! isset($periods[$period]))) {
            $today = now(config('booking.timezone'))->format('Y-m-d');
            $period = collect(array_keys($periods))->first(function (string $key) use ($today) {
                [$from, $until] = SaveWeeklySchedule::parsePeriodKey($key);

                return ($from === null || $from <= $today) && ($until === null || $until >= $today);
            }) ?? array_key_first($periods) ?? self::NEW_PERIOD;
        }

        if ($period === self::NEW_PERIOD || ! $userId) {
            return [
                'period' => self::NEW_PERIOD,
                'valid_from' => null,
                'valid_until' => null,
                'end_previous' => true,
                'days' => self::newWeek(),
            ];
        }

        [$from, $until] = SaveWeeklySchedule::parsePeriodKey($period);

        return [
            'period' => $period,
            'valid_from' => $from,
            'valid_until' => $until,
            'end_previous' => false,
            'days' => SaveWeeklySchedule::dayIntervals($userId, $from, $until),
        ];
    }

    /**
     * New period: Monday–Friday 08:00–16:00 (the only location is preselected).
     *
     * @return array<int, list<array<string, mixed>>>
     */
    private static function newWeek(): array
    {
        $locations = Location::query()->pluck('id');
        $interval = ['location_id' => $locations->count() === 1 ? $locations->first() : null, 'starts_at' => '08:00', 'ends_at' => '16:00'];

        return collect(Weekday::cases())
            ->mapWithKeys(fn (Weekday $day) => [$day->value => $day->value <= 5 ? [$interval] : []])
            ->all();
    }

    private static function load(Set $set, ?int $userId, ?string $period = null): void
    {
        foreach (self::stateFor($userId, $period) as $key => $value) {
            $set($key, $value);
        }
    }
}
