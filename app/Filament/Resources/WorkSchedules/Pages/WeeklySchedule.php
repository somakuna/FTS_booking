<?php

namespace App\Filament\Resources\WorkSchedules\Pages;

use App\Actions\Schedules\SaveWeeklySchedule;
use App\Enums\Weekday;
use App\Filament\Resources\WorkSchedules\WorkScheduleResource;
use App\Models\Location;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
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
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;

/**
 * Whole week of one user at once (docs/06-admin.md → Raspored): one row =
 * several days with the same location and hours. Saving replaces the rows
 * of the chosen validity period (SaveWeeklySchedule).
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
                Repeater::make('rows')
                    ->tip('Svaki red je radno vrijeme za odabrane dane. Primjer: Pon–Pet 08:00–14:00 Centar, pa Sri 15:00–19:00 Trnje.')
                    ->label('Radno vrijeme')
                    ->addActionLabel('Dodaj red')
                    ->defaultItems(0)
                    ->reorderable(false)
                    ->schema([
                        Grid::make(['default' => 1, 'lg' => 12])
                            ->schema([
                                CheckboxList::make('weekdays')
                                    ->tip('Dani na koje vrijedi ovaj red. Primjer: Pon, Uto, Sri, Čet, Pet.')
                                    ->label('Dani')
                                    ->options(Weekday::shortOptions())
                                    ->columns(7)
                                    ->required()
                                    ->columnSpan(['lg' => 5]),
                                Select::make('location_id')
                                    ->tip('Gdje djelatnik radi u to vrijeme. Primjer: Centar.')
                                    ->label('Lokacija')
                                    ->options(fn () => Location::query()->orderBy('sort')->pluck('name', 'id'))
                                    ->required()
                                    ->columnSpan(['lg' => 3]),
                                TimePicker::make('starts_at')
                                    ->tip('Početak, 24-satno. Primjer: 08:00.')
                                    ->label('Od')
                                    ->seconds(false)
                                    ->required()
                                    ->columnSpan(['lg' => 2]),
                                TimePicker::make('ends_at')
                                    ->tip('Kraj; zadnji termin mora završiti do tada. Primjer: 14:00.')
                                    ->label('Do')
                                    ->seconds(false)
                                    ->required()
                                    ->after('starts_at')
                                    ->columnSpan(['lg' => 2]),
                            ]),
                    ]),
            ]);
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

        try {
            $count = $saveWeeklySchedule(
                user: $user,
                rows: array_values($state['rows'] ?? []),
                validFrom: $state['valid_from'] ?? null,
                validUntil: $state['valid_until'] ?? null,
                replacing: $isNew ? null : SaveWeeklySchedule::parsePeriodKey($state['period']),
                endPrevious: $isNew && (bool) ($state['end_previous'] ?? false),
            );
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(collect($e->errors())
                ->mapWithKeys(fn (array $messages, string $key) => ['data.'.$key => $messages])
                ->all());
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
                'rows' => [['weekdays' => [1, 2, 3, 4, 5], 'location_id' => null, 'starts_at' => '08:00', 'ends_at' => '16:00']],
            ];
        }

        [$from, $until] = SaveWeeklySchedule::parsePeriodKey($period);

        return [
            'period' => $period,
            'valid_from' => $from,
            'valid_until' => $until,
            'end_previous' => false,
            'rows' => SaveWeeklySchedule::formRows($userId, $from, $until),
        ];
    }

    private static function load(Set $set, ?int $userId, ?string $period = null): void
    {
        foreach (self::stateFor($userId, $period) as $key => $value) {
            $set($key, $value);
        }
    }
}
