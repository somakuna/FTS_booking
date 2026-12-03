<?php

namespace App\Filament\Resources\Patients;

use App\Filament\RelationManagers\CommentsRelationManager;
use App\Filament\RelationManagers\MailLogsRelationManager;
use App\Filament\Resources\Patients\Pages\CreatePatient;
use App\Filament\Resources\Patients\Pages\EditPatient;
use App\Filament\Resources\Patients\Pages\ListPatients;
use App\Filament\Resources\Patients\Pages\PatientDuplicates;
use App\Filament\Resources\Patients\Pages\ViewPatient;
use App\Filament\Resources\Patients\RelationManagers\AppointmentsRelationManager;
use App\Filament\Resources\Patients\Schemas\PatientForm;
use App\Filament\Resources\Patients\Schemas\PatientInfolist;
use App\Filament\Resources\Patients\Tables\PatientsTable;
use App\Models\Patient;
use App\Services\Patients\PatientSearch;
use BackedEnum;
use Filament\GlobalSearch\GlobalSearchResult;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use UnitEnum;

/**
 * Patients. Names and contacts are encrypted, so lists and the global
 * search use PatientSearch, never SQL on PII (CLAUDE.md rule 6).
 */
class PatientResource extends Resource
{
    protected static ?string $model = Patient::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static string|UnitEnum|null $navigationGroup = 'Rad';

    protected static ?int $navigationSort = 50;

    protected static ?string $modelLabel = 'pacijent';

    protected static ?string $pluralModelLabel = 'pacijenti';

    protected static ?string $slug = 'pacijenti';

    public static function form(Schema $schema): Schema
    {
        return PatientForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return PatientInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return PatientsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            AppointmentsRelationManager::class,
            CommentsRelationManager::class,
            MailLogsRelationManager::class,
        ];
    }

    public static function getRecordTitle(?Model $record): string
    {
        /** @var ?Patient $record */
        return $record?->full_name ?? 'Pacijent';
    }

    public static function canEdit(Model $record): bool
    {
        /** @var Patient $record */
        return ! $record->isAnonymized();
    }

    public static function canDelete(Model $record): bool
    {
        return false; // GDPR erasure is "Anonimiziraj"
    }

    /** Needed so the global search box is shown; results come from PatientSearch. */
    public static function getGloballySearchableAttributes(): array
    {
        return ['id'];
    }

    /**
     * @return Collection<int, GlobalSearchResult>
     */
    public static function getGlobalSearchResults(string $search): Collection
    {
        return app(PatientSearch::class)->search($search, 10)
            ->map(fn (Patient $patient) => new GlobalSearchResult(
                title: $patient->full_name,
                url: static::getUrl('view', ['record' => $patient]),
                details: array_filter([
                    'Datum rođenja' => $patient->dateOfBirthAsDate()?->format('d.m.Y.'),
                    'Telefon' => $patient->phone,
                ]),
            ));
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPatients::route('/'),
            'create' => CreatePatient::route('/novi'),
            'duplicates' => PatientDuplicates::route('/duplikati'),
            'view' => ViewPatient::route('/{record}'),
            'edit' => EditPatient::route('/{record}/uredi'),
        ];
    }
}
