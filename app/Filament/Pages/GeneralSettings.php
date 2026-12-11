<?php

namespace App\Filament\Pages;

use App\Filament\Forms\TimeSelect;
use App\Filament\Resources\Services\Schemas\ServiceForm;
use App\Filament\Schemas\OnlineBookingSection;
use App\Services\Availability\StaffAssigner;
use App\Settings\BookingSettings;
use App\Settings\ClinicSettings;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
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

    protected static ?int $navigationSort = 100;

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
                                    ->tip('Svakih koliko minuta može početi termin. Primjer: 15 nudi 08:00, 08:15, 08:30…')
                                    ->label('Korak termina')
                                    ->options(ServiceForm::SLOT_STEPS)
                                    ->selectablePlaceholder(false)
                                    ->required(),
                                TextInput::make('min_booking_notice_hours')
                                    ->tip('Najmanje sati između online rezervacije i termina. Primjer: 24 = najkasnije dan prije.')
                                    ->label('Najava za rezervaciju')
                                    ->suffix('h')
                                    ->required()
                                    ->integer()
                                    ->minValue(0)
                                    ->maxValue(8760),
                                TextInput::make('min_cancel_notice_hours')
                                    ->tip('Do koliko sati prije termina pacijent može sam otkazati. Primjer: 24.')
                                    ->label('Najava za otkazivanje')
                                    ->suffix('h')
                                    ->required()
                                    ->integer()
                                    ->minValue(0)
                                    ->maxValue(8760),
                                TextInput::make('confirm_window_hours')
                                    ->tip('Koliko sati prije termina pacijent najranije može preko linka iz maila potvrditi dolazak; ranije gumb nije ponuđen. 0 = bilo kada. Otkazivanje i "Dodaj u kalendar" ovo ne mijenja. Primjer: 48 = potvrda tek u zadnja dva dana prije termina.')
                                    ->label('Potvrda dolaska najranije')
                                    ->helperText('Sati prije termina; 0 = bilo kada.')
                                    ->suffix('h')
                                    ->required()
                                    ->integer()
                                    ->minValue(0)
                                    ->maxValue(8760),
                                TextInput::make('max_booking_days')
                                    ->tip('Koliko dana unaprijed pacijenti vide slobodne termine. Primjer: 60 = otprilike dva mjeseca.')
                                    ->label('Najviše unaprijed')
                                    ->suffix('dana')
                                    ->required()
                                    ->integer()
                                    ->minValue(1)
                                    ->maxValue(730),
                                TextInput::make('verification_ttl_minutes')
                                    ->tip('Koliko pacijent ima vremena kliknuti link u mailu; nakon toga se termin oslobađa. Primjer: 60.')
                                    ->label('Rok za potvrdu online rezervacije')
                                    ->suffix('min')
                                    ->required()
                                    ->integer()
                                    ->minValue(5)
                                    ->maxValue(1440),
                                Select::make('staff_assignment')
                                    ->tip('Kako se kod online rezervacije bira djelatnik kad ih je više slobodno u istom terminu. Primjer: pacijent koji je već bio kod Ane dobiva Anu, ako je slobodna; inače najmanje zauzetog.')
                                    ->label('Dodjela osoblja')
                                    ->options(StaffAssigner::OPTIONS)
                                    ->selectablePlaceholder(false)
                                    ->required(),
                                TimeSelect::make('daily_agenda_time', step: 15)
                                    ->tip('Kada se šalje jutarnji mail s rasporedom, 24-satno. Primjer: 06:30.')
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
                            ->tip('Naziv ustanove u mailovima i na javnoj stranici. Primjer: Farmakoterapijsko savjetovalište.')
                            ->label('Naziv')
                            ->required()
                            ->maxLength(255)
                            ->columnSpanFull(),
                        TextInput::make('phone')
                            ->tip('Glavni telefon ustanove. Primjer: 01 234 5678.')
                            ->label('Telefon')
                            ->tel()
                            ->maxLength(50),
                        TextInput::make('email')
                            ->tip('Glavni email ustanove, ujedno adresa za odgovore na mailove. Primjer: info@ustanova.hr.')
                            ->label('Email')
                            ->email()
                            ->maxLength(255),
                        TextInput::make('website')
                            ->tip('Web stranica ustanove. Primjer: https://www.ustanova.hr.')
                            ->label('Web stranica')
                            ->url()
                            ->maxLength(2048),
                        TextInput::make('privacy_policy_url')
                            ->tip('Poveznica na politiku privatnosti, prikazuje se uz privolu. Primjer: https://www.ustanova.hr/privatnost.')
                            ->label('Politika privatnosti (URL)')
                            ->url()
                            ->maxLength(2048),
                        FileUpload::make('logo_path')
                            ->tip('Logo u mailovima i na javnoj stranici. Primjer: PNG širine oko 400 px.')
                            ->label('Logo')
                            ->image()
                            ->disk('public')
                            ->directory('branding')
                            ->maxSize(1024),
                        TextInput::make('retention_years')
                            ->tip('Nakon koliko godina bez aktivnosti se podaci pacijenta anonimiziraju. Primjer: 5.')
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
