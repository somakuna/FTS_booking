<?php

namespace App\Filament\Resources\Services\Schemas;

use App\Settings\BookingSettings;
use App\Support\HexColor;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

class ServiceForm
{
    /** Slot grid options in minutes (slots are aligned from midnight). */
    public const SLOT_STEPS = [5 => '5 min', 10 => '10 min', 15 => '15 min', 20 => '20 min', 30 => '30 min', 60 => '60 min'];

    public static function configure(Schema $schema): Schema
    {
        $global = app(BookingSettings::class);

        return $schema
            ->columns(1)
            ->components([
                Section::make('Osnovni podaci')
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')
                            ->tip('Naziv usluge na javnoj stranici i u mailovima. Primjer: Prvi pregled terapije.')
                            ->label('Naziv')
                            ->required()
                            ->maxLength(255),
                        TextInput::make('slug')
                            ->tip('Dio adrese javne stranice; prazno = automatski iz naziva. Primjer: prvi-pregled.')
                            ->label('Oznaka u URL-u')
                            ->helperText('Ostavite prazno za automatsku oznaku iz naziva.')
                            ->alphaDash()
                            ->maxLength(255)
                            ->unique(ignoreRecord: true),
                        Textarea::make('description')
                            ->tip('Kratak opis za pacijente pri odabiru usluge. Primjer: Pregled svih lijekova koje uzimate, oko 45 minuta.')
                            ->label('Opis')
                            ->helperText('Vidljivo pacijentima na javnoj stranici.')
                            ->rows(3)
                            ->columnSpanFull(),
                        Textarea::make('patient_instructions')
                            ->tip('Upute koje pacijent dobiva mailom uz potvrdu i podsjetnik. Primjer: Donesite sve lijekove u originalnim kutijama.')
                            ->label('Upute pacijentu')
                            ->helperText('Šalju se u mailovima (varijabla {upute_usluge}).')
                            ->rows(3)
                            ->columnSpanFull(),
                    ]),
                Section::make('Trajanje i ograničenje')
                    ->columns(4)
                    ->schema([
                        TextInput::make('duration_minutes')
                            ->tip('Koliko traje sam pregled, u minutama. Primjer: 45.')
                            ->label('Trajanje')
                            ->suffix('min')
                            ->required()
                            ->integer()
                            ->minValue(5)
                            ->maxValue(480)
                            ->default(30),
                        TextInput::make('buffer_before_minutes')
                            ->tip('Slobodno vrijeme prije termina (priprema); pacijent ga ne vidi. Primjer: 5.')
                            ->label('Pauza prije')
                            ->suffix('min')
                            ->required()
                            ->integer()
                            ->minValue(0)
                            ->maxValue(240)
                            ->default(0),
                        TextInput::make('buffer_after_minutes')
                            ->tip('Slobodno vrijeme nakon termina (bilješke, čišćenje). Primjer: 10.')
                            ->label('Pauza poslije')
                            ->suffix('min')
                            ->required()
                            ->integer()
                            ->minValue(0)
                            ->maxValue(240)
                            ->default(0),
                        TextInput::make('followup_after_days')
                            ->tip('Za koliko dana se predlaže kontrola. Primjer: 30 = kontrola za mjesec dana.')
                            ->label('Kontrola nakon')
                            ->suffix('dana')
                            ->helperText('Prijedlog datuma za "Zakaži kontrolu".')
                            ->integer()
                            ->minValue(1)
                            ->maxValue(3650),
                        TextInput::make('max_per_day')
                            ->tip('Koliko ovih termina jedan djelatnik smije imati u jednom danu, na svim lokacijama zajedno; prazno = bez ograničenja. Primjer: 2 = najviše dva prva savjetovanja dnevno.')
                            ->label('Najviše dnevno po djelatniku')
                            ->suffix('termina')
                            ->helperText('Prazno = bez ograničenja. Osoblje ga može svjesno prekoračiti ("Ručno vrijeme").')
                            ->placeholder('Bez ograničenja')
                            ->integer()
                            ->minValue(1)
                            ->maxValue(100),
                    ]),
                Section::make('Pravila rezerviranja')
                    ->description('Prazno = globalna postavka (prikazana sivo). Pravila vrijede samo za javno naručivanje.')
                    ->columns(4)
                    ->schema([
                        Select::make('slot_step_minutes')
                            ->tip('Svakih koliko minuta može početi termin; prazno = opća postavka. Primjer: 15 nudi 08:00, 08:15, 08:30…')
                            ->label('Korak termina')
                            ->options(self::SLOT_STEPS)
                            ->placeholder("Globalno ({$global->slot_step_minutes} min)"),
                        TextInput::make('min_booking_notice_hours')
                            ->tip('Najmanje sati između online rezervacije i termina; prazno = opća postavka. Primjer: 24 = najkasnije dan prije.')
                            ->label('Najava za rezervaciju')
                            ->suffix('h')
                            ->placeholder((string) $global->min_booking_notice_hours)
                            ->integer()
                            ->minValue(0)
                            ->maxValue(8760),
                        TextInput::make('min_cancel_notice_hours')
                            ->tip('Do koliko sati prije termina pacijent može sam otkazati; prazno = opća postavka. Primjer: 24.')
                            ->label('Najava za otkazivanje')
                            ->suffix('h')
                            ->placeholder((string) $global->min_cancel_notice_hours)
                            ->integer()
                            ->minValue(0)
                            ->maxValue(8760),
                        TextInput::make('max_booking_days')
                            ->tip('Koliko dana unaprijed se nude termini; prazno = opća postavka. Primjer: 60.')
                            ->label('Najviše unaprijed')
                            ->suffix('dana')
                            ->placeholder((string) $global->max_booking_days)
                            ->integer()
                            ->minValue(1)
                            ->maxValue(730),
                    ]),
                Section::make('Tko i gdje')
                    ->columns(2)
                    ->schema([
                        CheckboxList::make('locations')
                            ->tip('Lokacije na kojima se usluga obavlja. Primjer: samo Centar.')
                            ->label('Lokacije')
                            ->relationship('locations', 'name', fn (Builder $query) => $query->orderBy('sort'))
                            ->bulkToggleable(),
                        CheckboxList::make('users')
                            ->tip('Tko obavlja uslugu; samo njima se nude termini. Primjer: Ana i Ivo.')
                            ->label('Osoblje')
                            ->relationship('users', 'name', fn (Builder $query) => $query->where('is_active', true)->orderBy('name'))
                            ->bulkToggleable(),
                    ]),
                Section::make('Prikaz')
                    ->columns(4)
                    ->schema([
                        ColorPicker::make('color')
                            ->tip('Boja usluge u kalendaru kad se boja po usluzi. Primjer: plava za prvi pregled.')
                            ->label('Boja')
                            ->required()
                            ->regex(HexColor::PATTERN)
                            ->default(HexColor::DEFAULT),
                        TextInput::make('sort')
                            ->tip('Redoslijed na javnoj stranici, manji broj ide prvi. Primjer: 0.')
                            ->label('Redoslijed')
                            ->integer()
                            ->minValue(0)
                            ->default(0),
                        Toggle::make('is_active')
                            ->tip('Neaktivna usluga se ne nudi za nove termine, ni online ni ručno; stari ostaju. Primjer: usluga koja se privremeno ne radi.')
                            ->label('Aktivna')
                            ->default(true)
                            ->live()
                            ->inline(false),
                        Toggle::make('online_booking_enabled')
                            ->tip('Isključeno = pacijenti je ne vide na javnoj stranici, a osoblje je i dalje upisuje ručno. Primjer: kontrola koju dogovara samo djelatnik.')
                            ->label('Online naručivanje')
                            ->helperText(fn (Get $get) => $get('is_active') ? null : 'Neaktivna usluga se ne nudi nigdje.')
                            ->disabled(fn (Get $get) => ! $get('is_active'))
                            ->default(true)
                            ->inline(false),
                    ]),
            ]);
    }
}
