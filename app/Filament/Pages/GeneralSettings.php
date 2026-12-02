<?php

namespace App\Filament\Pages;

use App\Filament\Resources\Services\Schemas\ServiceForm;
use App\Filament\Schemas\OnlineBookingSection;
use App\Settings\BookingSettings;
use App\Settings\ClinicSettings;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * Booking rules, the global online switch, clinic details and retention
 * (docs/06-admin.md → Opće postavke).
 *
 * @property-read Schema $form
 */
class GeneralSettings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static string|UnitEnum|null $navigationGroup = 'Postavke';

    protected static ?int $navigationSort = 90;

    protected static ?string $navigationLabel = 'Opće postavke';

    protected static ?string $title = 'Opće postavke';

    protected static ?string $slug = 'opce-postavke';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public function mount(BookingSettings $booking, ClinicSettings $clinic): void
    {
        $this->form->fill([
            'booking' => $booking->toArray(),
            'clinic' => $clinic->toArray(),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->columns(1)
            ->components([
                Group::make()
                    ->statePath('booking')
                    ->schema([
                        Section::make('Pravila rezerviranja')
                            ->description('Vrijede za javno naručivanje; usluga ih može nadjačati. Admin ih može zaobići.')
                            ->columns(3)
                            ->schema([
                                Select::make('slot_step_minutes')
                                    ->label('Korak termina')
                                    ->options(ServiceForm::SLOT_STEPS)
                                    ->selectablePlaceholder(false)
                                    ->required(),
                                TextInput::make('min_booking_notice_hours')
                                    ->label('Najava za rezervaciju')
                                    ->suffix('h')
                                    ->required()
                                    ->integer()
                                    ->minValue(0)
                                    ->maxValue(8760),
                                TextInput::make('min_cancel_notice_hours')
                                    ->label('Najava za otkazivanje')
                                    ->suffix('h')
                                    ->required()
                                    ->integer()
                                    ->minValue(0)
                                    ->maxValue(8760),
                                TextInput::make('max_booking_days')
                                    ->label('Najviše unaprijed')
                                    ->suffix('dana')
                                    ->required()
                                    ->integer()
                                    ->minValue(1)
                                    ->maxValue(730),
                                TextInput::make('verification_ttl_minutes')
                                    ->label('Rok za potvrdu online rezervacije')
                                    ->suffix('min')
                                    ->required()
                                    ->integer()
                                    ->minValue(5)
                                    ->maxValue(1440),
                                Select::make('staff_assignment')
                                    ->label('Dodjela osoblja')
                                    ->options(['least_busy' => 'Najmanje zauzet'])
                                    ->selectablePlaceholder(false)
                                    ->required(),
                                TimePicker::make('daily_agenda_time')
                                    ->label('Slanje dnevnog rasporeda')
                                    ->required(),
                            ]),
                        OnlineBookingSection::make('Glavni prekidač. Kad je isključeno, javna stranica prikazuje samo poruku. Postojeći termini, podsjetnici i interni unos rade i dalje.'),
                    ]),
                Section::make('Podaci ustanove')
                    ->statePath('clinic')
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')
                            ->label('Naziv')
                            ->required()
                            ->maxLength(255)
                            ->columnSpanFull(),
                        TextInput::make('phone')
                            ->label('Telefon')
                            ->tel()
                            ->maxLength(50),
                        TextInput::make('email')
                            ->label('Email')
                            ->email()
                            ->maxLength(255),
                        TextInput::make('website')
                            ->label('Web stranica')
                            ->url()
                            ->maxLength(2048),
                        TextInput::make('privacy_policy_url')
                            ->label('Politika privatnosti (URL)')
                            ->url()
                            ->maxLength(2048),
                        FileUpload::make('logo_path')
                            ->label('Logo')
                            ->image()
                            ->disk('public')
                            ->directory('branding')
                            ->maxSize(1024),
                        TextInput::make('retention_years')
                            ->label('Rok čuvanja podataka pacijenata')
                            ->helperText('Godine od zadnje aktivnosti, nakon toga se podaci anonimiziraju.')
                            ->suffix('god.')
                            ->required()
                            ->integer()
                            ->minValue(1)
                            ->maxValue(30),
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
                            ->label('Spremi')
                            ->submit('save')
                            ->keyBindings(['mod+s']),
                    ]),
                ]),
        ]);
    }

    public function save(BookingSettings $booking, ClinicSettings $clinic): void
    {
        $state = $this->form->getState();

        $bookingData = $state['booking'];
        $bookingData['daily_agenda_time'] = substr((string) $bookingData['daily_agenda_time'], 0, 5);

        $booking->fill($bookingData)->save();
        $clinic->fill($state['clinic'])->save();

        Notification::make()
            ->success()
            ->title('Postavke su spremljene.')
            ->send();
    }
}
