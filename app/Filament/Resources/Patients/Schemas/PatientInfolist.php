<?php

namespace App\Filament\Resources\Patients\Schemas;

use App\Filament\Support\Tags;
use App\Models\Patient;
use App\Models\Tag;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class PatientInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Callout::make('Anonimizirani pacijent')
                ->description(fn (Patient $record) => 'Osobni podaci obrisani '.$record->anonymized_at?->setTimezone(config('booking.timezone'))->format('d.m.Y.').'.')
                ->visible(fn (Patient $record) => $record->isAnonymized()),
            Section::make()->columns(3)->schema([
                TextEntry::make('first_name')->label('Ime')->placeholder('—'),
                TextEntry::make('last_name')->label('Prezime')->placeholder('—'),
                TextEntry::make('dob')
                    ->label('Datum rođenja')
                    ->state(fn (Patient $record) => $record->dateOfBirthAsDate()?->format('d.m.Y.'))
                    ->placeholder('—'),
                TextEntry::make('phone')->label('Telefon')->placeholder('—'),
                TextEntry::make('email')->label('Email')->placeholder('—'),
                TextEntry::make('privacy_consent_at')->label('Privola (online)')->dateTime()->placeholder('—'),
                Tags::entry(Tag::TYPE_PATIENT)->columnSpanFull(),
            ]),
        ]);
    }
}
