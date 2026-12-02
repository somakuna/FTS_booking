<?php

namespace App\Filament\Resources\Users\Schemas;

use App\Filament\Schemas\OnlineBookingSection;
use App\Models\User;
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
                            ->label('Ime i prezime')
                            ->required()
                            ->maxLength(255),
                        TextInput::make('email')
                            ->label('Email')
                            ->email()
                            ->required()
                            ->maxLength(255)
                            ->unique(ignoreRecord: true),
                        TextInput::make('password')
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
                            ->label('Boja u kalendaru')
                            ->required()
                            ->default('#0891b2'),
                        Toggle::make('is_active')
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
                            ->hiddenLabel()
                            ->relationship('services', 'name', fn (Builder $query) => $query->orderBy('sort'))
                            ->columns(2)
                            ->bulkToggleable(),
                    ]),
                Section::make('Obavijesti emailom')
                    ->columns(3)
                    ->schema([
                        Toggle::make('notify_new_booking')
                            ->label('Nova rezervacija')
                            ->default(true),
                        Toggle::make('notify_cancellation')
                            ->label('Otkazivanje')
                            ->default(true),
                        Toggle::make('notify_daily_agenda')
                            ->label('Dnevni raspored')
                            ->default(true),
                    ]),
                OnlineBookingSection::make('Kad je isključeno, termini ovog korisnika se ne nude javno. Interni unos radi i dalje.'),
            ]);
    }
}
