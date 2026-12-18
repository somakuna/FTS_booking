<?php

namespace App\Filament\Resources\Appointments\Schemas;

use App\Enums\AppointmentStatus;
use App\Filament\Resources\Appointments\AppointmentResource;
use App\Filament\Resources\Patients\PatientResource;
use App\Filament\Support\LocationBadge;
use App\Filament\Support\Tags;
use App\Models\Appointment;
use App\Models\Tag;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class AppointmentInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Callout::make('Uneseno izvan pravila')
                ->warning()
                ->description('Termin je unesen, premješten ili produžen izvan rasporeda ili preko drugog termina.')
                ->visible(fn (Appointment $record) => $record->outside_policy),
            Grid::make(2)->schema([
                Section::make('Termin')->columns(2)->schema([
                    TextEntry::make('starts_at')->label('Početak')->dateTime('l, d.m.Y. H:i'),
                    TextEntry::make('ends_at')->label('Kraj')->dateTime('H:i')
                        // Set by hand ("Promijeni kraj"): the service's length next to it.
                        ->suffix(fn (Appointment $record) => $record->service && $record->durationMinutes() !== $record->service->duration_minutes
                            ? " ({$record->durationMinutes()} min, usluga {$record->service->duration_minutes} min)"
                            : null),
                    TextEntry::make('service.name')->label('Usluga'),
                    TextEntry::make('location.name')->label('Lokacija')->badge()->color(fn (Appointment $record) => LocationBadge::color($record->location)),
                    TextEntry::make('user.name')->label('Djelatnik'),
                    TextEntry::make('status')->label('Status')->badge(),
                    TextEntry::make('source')->label('Izvor'),
                    TextEntry::make('creator.name')->label('Unio')->placeholder('Pacijent (online)'),
                    TextEntry::make('followupOf.starts_at')
                        ->label('Kontrola nakon termina')
                        ->dateTime('d.m.Y. H:i')
                        ->url(fn (Appointment $record) => $record->followup_of_id
                            ? AppointmentResource::getUrl('view', ['record' => $record->followup_of_id])
                            : null)
                        ->visible(fn (Appointment $record) => $record->followup_of_id !== null),
                    Tags::entry(Tag::TYPE_APPOINTMENT)->columnSpanFull(),
                ]),
                Section::make('Pacijent')->columns(2)->schema([
                    TextEntry::make('patient.full_name')
                        ->label('Ime i prezime')
                        ->url(fn (Appointment $record) => $record->patient ? PatientResource::getUrl('view', ['record' => $record->patient]) : null)
                        ->columnSpanFull(),
                    TextEntry::make('patient.phone')->label('Telefon')->placeholder('—'),
                    TextEntry::make('patient.email')->label('Email')->placeholder('—'),
                    TextEntry::make('patient_dob')
                        ->label('Datum rođenja')
                        ->state(fn (Appointment $record) => $record->patient?->dateOfBirthAsDate()?->format('d.m.Y.'))
                        ->placeholder('—'),
                    // The patient's own tags (e.g. "provjeri-kontakt") seen from the appointment too.
                    TextEntry::make('patient_tags')
                        ->label('Tagovi pacijenta')
                        ->badge()
                        ->state(fn (Appointment $record) => $record->patient ? Tags::names($record->patient, Tag::TYPE_PATIENT) : [])
                        ->color(fn (string $state) => Tags::color($state, Tag::TYPE_PATIENT))
                        ->url(fn (Appointment $record) => $record->patient ? PatientResource::getUrl('view', ['record' => $record->patient]) : null)
                        ->placeholder('—'),
                ]),
            ]),
            Section::make('Dodatna polja')
                ->schema([
                    TextEntry::make('custom_fields')
                        ->hiddenLabel()
                        ->state(fn (Appointment $record) => collect($record->custom_fields ?? [])
                            ->map(fn (array $field) => $field['label'].': '.self::answer($field['value']))
                            ->values()
                            ->all())
                        ->listWithLineBreaks()
                        ->bulleted(),
                ])
                ->visible(fn (Appointment $record) => filled($record->custom_fields)),
            Section::make('Otkazivanje')
                ->columns(3)
                ->schema([
                    TextEntry::make('cancelled_at')->label('Otkazano')->dateTime(),
                    TextEntry::make('cancelled_by')
                        ->label('Otkazao')
                        ->formatStateUsing(fn ($state) => $state?->value === 'patient' ? 'Pacijent' : 'Ustanova'),
                    TextEntry::make('cancellation_reason')->label('Razlog')->placeholder('—'),
                ])
                ->visible(fn (Appointment $record) => $record->status === AppointmentStatus::Cancelled),
            Section::make('Povijest')
                ->columns(3)
                ->collapsed()
                ->schema([
                    TextEntry::make('created_at')->label('Kreirano')->dateTime(),
                    TextEntry::make('verified_at')->label('Email potvrđen')->dateTime()->placeholder('—'),
                    TextEntry::make('patient_confirmed_at')->label('Potvrdio dolazak')->dateTime()->placeholder('—'),
                    TextEntry::make('arrived_at')->label('Došao')->dateTime()->placeholder('—'),
                    TextEntry::make('completed_at')->label('Završen')->dateTime()->placeholder('—'),
                ]),
        ]);
    }

    private static function answer(mixed $value): string
    {
        return match (true) {
            is_bool($value) => $value ? 'da' : 'ne',
            is_array($value) => implode(', ', $value),
            default => (string) $value,
        };
    }
}
