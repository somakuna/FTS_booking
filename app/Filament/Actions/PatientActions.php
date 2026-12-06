<?php

namespace App\Filament\Actions;

use App\Actions\Patients\AnonymizePatient;
use App\Actions\Patients\MergePatients;
use App\Filament\Resources\Appointments\AppointmentResource;
use App\Filament\Resources\Patients\PatientResource;
use App\Filament\Resources\Patients\Schemas\PatientForm;
use App\Models\Patient;
use App\Services\Patients\PatientExport;
use App\Services\Patients\PatientSearch;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;

/**
 * Patient detail actions (docs/06-admin.md → Pacijenti).
 */
final class PatientActions
{
    private const FIELD_LABELS = [
        'first_name' => 'Ime',
        'last_name' => 'Prezime',
        'date_of_birth' => 'Datum rođenja',
        'phone' => 'Telefon',
        'email' => 'Email',
    ];

    public static function newAppointment(): Action
    {
        return Action::make('newAppointment')
            ->label('Novi termin')
            ->icon(Heroicon::OutlinedCalendarDays)
            ->visible(fn (Patient $record) => ! $record->isAnonymized())
            ->url(fn (Patient $record) => AppointmentResource::getUrl('create', ['patient' => $record->id]));
    }

    /**
     * "Spoji s…": this patient stays, the chosen one is merged into it.
     * `?action=merge&actionArguments[duplicate]=ID` opens it prefilled
     * (from "Mogući duplikati").
     */
    public static function merge(): Action
    {
        return Action::make('merge')
            ->label('Spoji s…')
            ->icon(Heroicon::OutlinedArrowsPointingIn)
            ->color('gray')
            ->visible(fn (Patient $record) => ! $record->isAnonymized())
            ->modalHeading('Spoji pacijente')
            ->modalDescription('Termini, komentari i tagovi drugog zapisa prelaze na ovaj. Drugi zapis se briše.')
            ->modalSubmitActionLabel('Spoji')
            ->fillForm(fn (array $arguments) => ['duplicate_id' => $arguments['duplicate'] ?? null])
            ->schema([
                Select::make('duplicate_id')
                    ->tip('Zapis koji se briše; njegovi termini, komentari i tagovi prelaze na ovog pacijenta. Primjer: isti pacijent upisan dvaput s drugim telefonom.')
                    ->label('Drugi zapis (bit će obrisan)')
                    ->required()
                    ->searchable()
                    ->searchDebounce(400)
                    ->getSearchResultsUsing(fn (string $search, Patient $record) => app(PatientSearch::class)->search($search, 20)
                        ->reject(fn (Patient $p) => $p->is($record))
                        ->mapWithKeys(fn (Patient $p) => [$p->id => PatientForm::label($p)])
                        ->all())
                    ->getOptionLabelUsing(fn ($value) => PatientForm::label(Patient::query()->find($value)))
                    ->live(),
                ...collect(self::FIELD_LABELS)->map(fn (string $label, string $field) => Radio::make("choices.{$field}")
                    ->label($label)
                    ->tip('Zapisi se razlikuju u ovom podatku; odaberi koju vrijednost zadržati. Primjer: noviji broj telefona.')
                    ->options(fn (Get $get, Patient $record) => self::fieldOptions($record, self::duplicate($get), $field))
                    ->default('primary')
                    ->visible(fn (Get $get, Patient $record) => count(self::fieldOptions($record, self::duplicate($get), $field)) > 1))
                    ->values()
                    ->all(),
            ])
            ->action(function (Patient $record, array $data) {
                $duplicate = Patient::query()->findOrFail($data['duplicate_id']);

                app(MergePatients::class)($record, $duplicate, $data['choices'] ?? [], auth()->user());

                Notification::make()->success()->title('Pacijenti su spojeni.')->send();
            });
    }

    /**
     * "Provjeri kontakt": the patient gave a different email/phone at an
     * online booking (docs/07-pacijenti.md → Drugačiji kontakt). Ticked
     * fields are taken over; the rest is dropped; the tag goes away.
     */
    public static function checkContact(): Action
    {
        $line = fn (?string $old, ?string $new) => ($new ?? '—').' (sada: '.($old ?: '—').')';

        return Action::make('checkContact')
            ->label('Provjeri kontakt')
            ->icon(Heroicon::OutlinedExclamationTriangle)
            ->color('warning')
            ->visible(fn (Patient $record) => ! $record->isAnonymized() && $record->hasPendingContact())
            ->modalHeading('Drugačiji kontakt iz online rezervacije')
            ->modalDescription('Pacijent je kod naručivanja upisao kontakt koji se razlikuje od onoga u kartonu. Prije preuzimanja provjeri s pacijentom (npr. poziv na broj iz kartona): online ga može upisati i netko tko zna datum rođenja i broj. Ništa označeno = zadrži postojeći (npr. tipfeler).')
            ->modalSubmitActionLabel('Spremi')
            ->modalCancelActionLabel('Odustani')
            ->schema(fn (Patient $record) => array_values(array_filter([
                filled($record->pending_email) ? Checkbox::make('take_email')
                    ->label('Novi email: '.$line($record->email, $record->pending_email))
                    ->tip('Označi ako je novi email ispravan; zamijenit će stari u kartonu. Primjer: pacijent je promijenio adresu.') : null,
                filled($record->pending_phone) ? Checkbox::make('take_phone')
                    ->label('Novi telefon: '.$line($record->phone, $record->pending_phone))
                    ->tip('Označi ako je novi broj ispravan; zamijenit će stari u kartonu. Primjer: novi broj mobitela.') : null,
            ])))
            ->action(function (Patient $record, array $data) {
                $takeOver = array_keys(array_filter(['email' => $data['take_email'] ?? false, 'phone' => $data['take_phone'] ?? false]));
                $record->resolvePendingContact($takeOver);

                Notification::make()->success()
                    ->title($takeOver === [] ? 'Zadržan je postojeći kontakt.' : 'Kontakt je ažuriran.')
                    ->send();
            });
    }

    public static function export(): Action
    {
        return Action::make('gdprExport')
            ->label('Izvoz podataka (GDPR)')
            ->icon(Heroicon::OutlinedArrowDownTray)
            ->color('gray')
            ->visible(fn (Patient $record) => ! $record->isAnonymized())
            ->action(fn (Patient $record) => app(PatientExport::class)->download($record, auth()->user()));
    }

    public static function anonymize(): Action
    {
        return Action::make('anonymize')
            ->label('Anonimiziraj')
            ->icon(Heroicon::OutlinedTrash)
            ->color('danger')
            ->visible(fn (Patient $record) => ! $record->isAnonymized())
            ->modalHeading('Anonimiziraj pacijenta')
            ->modalDescription('Trajno briše ime, kontakt, datum rođenja, odgovore iz termina i komentare. Termini ostaju bez osobnih podataka, radi statistike. Ovo se ne može poništiti.')
            ->modalSubmitActionLabel('Anonimiziraj')
            ->schema([
                Callout::make('Brisanje na zahtjev pacijenta (GDPR).')->danger(),
                TextInput::make('confirm')
                    ->tip('Upiši ANONIMIZIRAJ velikim slovima da potvrdiš trajno brisanje osobnih podataka.')
                    ->label('Za potvrdu upiši ANONIMIZIRAJ')
                    ->required()
                    ->in(['ANONIMIZIRAJ'])
                    ->validationMessages(['in' => 'Upiši ANONIMIZIRAJ velikim slovima.']),
            ])
            ->action(function (Patient $record) {
                app(AnonymizePatient::class)($record, auth()->user());

                Notification::make()->success()->title('Pacijent je anonimiziran.')->send();
            })
            ->successRedirectUrl(fn (Patient $record) => PatientResource::getUrl('view', ['record' => $record]));
    }

    private static function duplicate(Get $get): ?Patient
    {
        $id = $get('duplicate_id');

        return filled($id) ? self::findPatient((int) $id) : null;
    }

    /** Memoized per request: decrypting is not free. */
    private static function findPatient(int $id): ?Patient
    {
        return once(fn () => Patient::query()->find($id));
    }

    /**
     * Distinct non-empty values of a field: 'primary' / 'duplicate' => value.
     *
     * @return array<string, string>
     */
    private static function fieldOptions(Patient $primary, ?Patient $duplicate, string $field): array
    {
        if (! $duplicate) {
            return [];
        }

        $options = array_filter([
            'primary' => (string) $primary->{$field},
            'duplicate' => (string) $duplicate->{$field},
        ], 'filled');

        return count(array_unique($options)) > 1 ? $options : [];
    }
}
