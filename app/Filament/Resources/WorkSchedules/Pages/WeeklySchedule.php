<?php

namespace App\Filament\Resources\WorkSchedules\Pages;

use App\Actions\Schedules\SaveWeeklySchedule;
use App\Enums\Weekday;
use App\Filament\Resources\WorkSchedules\WorkScheduleResource;
use App\Models\Location;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Enums\IconPosition;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;

/**
 * Whole week of one user at once (docs/06-admin.md → Raspored), without
 * cards: one plain row per day (works? location, from, to) and an optional
 * second interval ("Podijeljeno") for split shifts or a second location.
 * Saving replaces the rows of the chosen validity period (SaveWeeklySchedule).
 *
 * @property-read Schema $form
 */
class WeeklySchedule extends Page
{
    public const NEW_PERIOD = 'new';

    /** Intervals per day this page can show. */
    public const MAX_INTERVALS = 2;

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
                Grid::make(['default' => 1, 'md' => 2, 'xl' => 4])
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
                Callout::make('Ovaj period ima više od dva vremena u nekom danu.')
                    ->description('Takav raspored uredite u popisu unosa (pojedinačno), inače bi se višak izgubio.')
                    ->warning()
                    ->visible(fn (Get $get) => (bool) $get('too_many')),
                Actions::make([
                    Action::make('copyMonday')
                        ->label('Kopiraj ponedjeljak na Uto–Pet')
                        ->tooltip('Utorak–petak dobivaju isto radno vrijeme kao ponedjeljak (dosadašnje vrijeme tih dana se zamjenjuje).')
                        ->icon('heroicon-o-document-duplicate')
                        ->link()
                        ->action(fn (self $livewire) => $livewire->copyDay(Weekday::Monday, [Weekday::Tuesday, Weekday::Wednesday, Weekday::Thursday, Weekday::Friday])),
                ]),
                self::headerRow(),
                ...array_map(fn (Weekday $day) => self::dayRow($day, $locations), Weekday::cases()),
            ]);
    }

    /**
     * Column titles once above the days; they carry the tooltips, so the
     * fields of each day stay on one line (CLAUDE.md rule 12, docs/06-admin.md).
     */
    public const COLUMN_TIPS = [
        'Dan' => 'Kvačica = djelatnik taj dan radi. Primjer: isključi subotu i nedjelju.',
        'Lokacija' => 'Gdje djelatnik radi u to vrijeme. Primjer: Centar.',
        'Od' => 'Početak, 24-satno. Primjer: 08:00.',
        'Do' => 'Kraj; zadnji termin mora završiti do tada. Primjer: 14:00.',
        'Podijeljeno' => 'Drugo vrijeme istog dana, npr. popodne ili na drugoj lokaciji. Primjer: 08:00–12:00 Centar i 15:00–19:00 Trnje.',
    ];

    private static function headerRow(): Grid
    {
        $title = fn (string $label) => Text::make($label)
            ->weight(FontWeight::SemiBold)
            ->icon(Heroicon::OutlinedQuestionMarkCircle)
            ->iconPosition(IconPosition::After)
            ->tooltip(self::COLUMN_TIPS[$label]);

        return Grid::make(['default' => 1, 'md' => 12])
            ->extraAttributes(['class' => 'max-md:hidden'])
            ->schema([
                $title('Dan')->columnSpan(['md' => 2]),
                Grid::make(['default' => 1, 'md' => 10])
                    ->schema([
                        $title('Lokacija')->columnSpan(['md' => 4]),
                        $title('Od')->columnSpan(['md' => 2]),
                        $title('Do')->columnSpan(['md' => 2]),
                        $title('Podijeljeno')->columnSpan(['md' => 2]),
                    ])
                    ->columnSpan(['md' => 10]),
            ]);
    }

    /**
     * @param  array<int, string>  $locations
     */
    private static function dayRow(Weekday $day, array $locations): Grid
    {
        $path = "days.{$day->value}";

        $interval = fn (string $suffix) => [
            Select::make("{$path}.location_id{$suffix}")
                ->hiddenLabel()
                ->placeholder('Lokacija')
                ->options($locations)
                ->required()
                ->columnSpan(['md' => 4]),
            TimePicker::make("{$path}.starts_at{$suffix}")
                ->hiddenLabel()
                ->placeholder('Od')
                ->seconds(false)
                ->required()
                ->columnSpan(['md' => 2]),
            TimePicker::make("{$path}.ends_at{$suffix}")
                ->hiddenLabel()
                ->placeholder('Do')
                ->seconds(false)
                ->required()
                ->after("{$path}.starts_at{$suffix}")
                ->columnSpan(['md' => 2]),
        ];

        return Grid::make(['default' => 1, 'md' => 12])->schema([
            Checkbox::make("{$path}.works")
                ->label($day->getLabel())
                ->live()
                ->columnSpan(['md' => 2]),
            Grid::make(['default' => 1, 'md' => 10])
                ->schema([
                    ...$interval(''),
                    Checkbox::make("{$path}.split")
                        ->label('Podijeljeno')
                        ->live()
                        ->columnSpan(['md' => 2]),
                    Grid::make(['default' => 1, 'md' => 10])
                        ->schema($interval('_2'))
                        ->visible(fn (Get $get) => (bool) $get("{$path}.split"))
                        ->columnSpanFull(),
                ])
                ->visible(fn (Get $get) => (bool) $get("{$path}.works"))
                ->columnSpan(['md' => 10]),
        ]);
    }

    /**
     * @param  list<Weekday>  $to
     */
    public function copyDay(Weekday $from, array $to): void
    {
        foreach ($to as $day) {
            $this->data['days'][$day->value] = $this->data['days'][$from->value] ?? self::dayState([]);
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
                            ->disabled(fn (self $livewire) => (bool) ($livewire->data['too_many'] ?? false))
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
        abort_if((bool) ($this->data['too_many'] ?? false), 403);

        $state = $this->form->getState();
        $user = User::query()->findOrFail($state['user_id']);
        $isNew = $state['period'] === self::NEW_PERIOD;

        $rows = [];

        foreach ($state['days'] ?? [] as $weekday => $day) {
            foreach (self::intervalsFromState($day) as $interval) {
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
     * Form state of a day → intervals for SaveWeeklySchedule.
     *
     * @param  array<string, mixed>  $day
     * @return list<array{location_id: mixed, starts_at: mixed, ends_at: mixed}>
     */
    public static function intervalsFromState(array $day): array
    {
        if (! ($day['works'] ?? false)) {
            return [];
        }

        $intervals = [['location_id' => $day['location_id'] ?? null, 'starts_at' => $day['starts_at'] ?? null, 'ends_at' => $day['ends_at'] ?? null]];

        if ($day['split'] ?? false) {
            $intervals[] = ['location_id' => $day['location_id_2'] ?? null, 'starts_at' => $day['starts_at_2'] ?? null, 'ends_at' => $day['ends_at_2'] ?? null];
        }

        return $intervals;
    }

    /**
     * Intervals of a day → form state (at most MAX_INTERVALS).
     *
     * @param  list<array{location_id: mixed, starts_at: mixed, ends_at: mixed}>  $intervals
     * @return array<string, mixed>
     */
    public static function dayState(array $intervals): array
    {
        [$first, $second] = [$intervals[0] ?? null, $intervals[1] ?? null];

        return [
            'works' => $first !== null,
            'location_id' => $first['location_id'] ?? null,
            'starts_at' => $first['starts_at'] ?? null,
            'ends_at' => $first['ends_at'] ?? null,
            'split' => $second !== null,
            'location_id_2' => $second['location_id'] ?? null,
            'starts_at_2' => $second['starts_at'] ?? null,
            'ends_at_2' => $second['ends_at'] ?? null,
        ];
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
                'too_many' => false,
                'days' => self::newWeek(),
            ];
        }

        [$from, $until] = SaveWeeklySchedule::parsePeriodKey($period);
        $intervals = SaveWeeklySchedule::dayIntervals($userId, $from, $until);

        return [
            'period' => $period,
            'valid_from' => $from,
            'valid_until' => $until,
            'end_previous' => false,
            'too_many' => collect($intervals)->contains(fn (array $day) => count($day) > self::MAX_INTERVALS),
            'days' => array_map(self::dayState(...), $intervals),
        ];
    }

    /**
     * New period: Monday–Friday 08:00–16:00 (the only location is preselected).
     *
     * @return array<int, array<string, mixed>>
     */
    private static function newWeek(): array
    {
        $locations = Location::query()->pluck('id');
        $interval = ['location_id' => $locations->count() === 1 ? $locations->first() : null, 'starts_at' => '08:00', 'ends_at' => '16:00'];

        return collect(Weekday::cases())
            ->mapWithKeys(fn (Weekday $day) => [$day->value => self::dayState($day->value <= 5 ? [$interval] : [])])
            ->all();
    }

    private static function load(Set $set, ?int $userId, ?string $period = null): void
    {
        foreach (self::stateFor($userId, $period) as $key => $value) {
            $set($key, $value);
        }
    }
}
