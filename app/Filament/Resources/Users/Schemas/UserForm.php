<?php

namespace App\Filament\Resources\Users\Schemas;

use App\Filament\Schemas\OnlineBookingSection;
use App\Models\User;
use App\Support\HexColor;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rules\Password;

class UserForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Osnovni podaci')
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')
                            ->tip('Ime kako ga vide kolege i pacijenti u mailovima. Primjer: mr. pharm. Ana Horvat.')
                            ->label('Ime i prezime')
                            ->required()
                            ->maxLength(255),
                        TextInput::make('email')
                            ->tip('Za prijavu u sustav i za obavijesti. Primjer: ana.horvat@ustanova.hr.')
                            ->label('Email')
                            ->email()
                            ->required()
                            ->maxLength(255)
                            ->unique(ignoreRecord: true),
                        TextInput::make('password')
                            ->tip('Najmanje 12 znakova; ne smije biti u bazi procurjelih lozinki. Primjer: tri nepovezane riječi i broj.')
                            ->label(fn (string $operation) => $operation === 'create' ? 'Lozinka' : 'Nova lozinka')
                            ->helperText(fn (string $operation) => $operation === 'create'
                                ? 'Najmanje 12 znakova. Korisnik je može promijeniti u svom profilu.'
                                : 'Ostavite prazno da lozinka ostane ista.')
                            ->password()
                            ->revealable()
                            ->required(fn (string $operation) => $operation === 'create')
                            ->rule(Password::default())
                            ->dehydrated(fn (?string $state) => filled($state))
                            ->autocomplete('new-password'),
                        ColorPicker::make('color')
                            ->tip('Boja djelatnika u kalendaru. Primjer: crvena za Anu, zelena za Ivu.')
                            ->label('Boja u kalendaru')
                            ->required()
                            ->regex(HexColor::PATTERN)
                            ->default(HexColor::DEFAULT),
                        Toggle::make('is_active')
                            ->tip('Neaktivan korisnik se ne može prijaviti ni primati termine; podaci ostaju. Primjer: djelatnik koji je otišao.')
                            ->label('Aktivan')
                            ->helperText('Neaktivni korisnici se ne mogu prijaviti i ne primaju online termine.')
                            ->default(true)
                            // Nobody can lock themselves out.
                            ->disabled(fn (?User $record) => $record?->is(auth()->user()) ?? false)
                            ->columnSpanFull(),
                    ]),
                Section::make('Usluge')
                    ->schema([
                        CheckboxList::make('services')
                            ->tip('Usluge koje djelatnik obavlja; samo za njih dobiva termine. Primjer: Prvi pregled i Kontrola.')
                            ->hiddenLabel()
                            ->relationship('services', 'name', fn (Builder $query) => $query->orderBy('sort'))
                            ->columns(2)
                            ->bulkToggleable(),
                    ]),
                Section::make('Obavijesti emailom')
                    ->columns(3)
                    ->schema([
                        Toggle::make('notify_new_booking')
                            ->tip('Mail kad pacijent online rezervira termin kod vas. Primjer: uključi ako sami pratite svoj raspored.')
                            ->label('Nova rezervacija')
                            ->default(false),
                        Toggle::make('notify_cancellation')
                            ->tip('Mail kad pacijent otkaže termin kod vas. Primjer: korisno kad zovete nekog s liste čekanja.')
                            ->label('Otkazivanje')
                            ->default(false),
                        Toggle::make('notify_daily_agenda')
                            ->tip('Jutarnji mail s vašim današnjim terminima. Primjer: u 06:30 popis pacijenata za taj dan.')
                            ->label('Dnevni raspored')
                            ->default(false),
                    ]),
                OnlineBookingSection::make('Kad je isključeno, termini ovog korisnika se ne nude javno. Interni unos radi i dalje.'),
            ]);
    }
}
