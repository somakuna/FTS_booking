<?php

namespace App\Filament\Resources\Patients\Pages;

use App\Filament\Resources\Patients\PatientResource;
use App\Filament\Resources\Patients\Schemas\PatientForm;
use App\Models\Patient;
use App\Services\Patients\DuplicateFinder;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;

/**
 * "Mogući duplikati" (docs/07-pacijenti.md → Duplikati): pairs found by
 * DuplicateFinder after decryption. "Spoji" opens the merge action on the
 * first patient; "Nije duplikat" hides the pair for good.
 */
class PatientDuplicates extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string $resource = PatientResource::class;

    protected static ?string $title = 'Mogući duplikati';

    private const REASONS = [
        'phone' => 'isti telefon',
        'email' => 'isti email',
        'name_dob' => 'isto ime, prezime i datum rođenja',
    ];

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(fn () => app(DuplicateFinder::class)->pairs()
                ->mapWithKeys(fn (array $pair) => [
                    $pair['patient']->id.'-'.$pair['other']->id => [
                        'patient_id' => $pair['patient']->id,
                        'other_id' => $pair['other']->id,
                        'patient' => PatientForm::label($pair['patient']),
                        'other' => PatientForm::label($pair['other']),
                        'reasons' => array_map(fn (string $r) => self::REASONS[$r] ?? $r, $pair['reasons']),
                    ],
                ])
                ->all())
            ->columns([
                TextColumn::make('patient')
                    ->label('Pacijent')
                    ->url(fn (array $record) => PatientResource::getUrl('view', ['record' => $record['patient_id']]), shouldOpenInNewTab: true),
                TextColumn::make('other')
                    ->label('Mogući duplikat')
                    ->url(fn (array $record) => PatientResource::getUrl('view', ['record' => $record['other_id']]), shouldOpenInNewTab: true),
                TextColumn::make('reasons')
                    ->label('Razlog')
                    ->badge()
                    ->color('warning'),
            ])
            ->recordActions([
                Action::make('merge')
                    ->label('Spoji')
                    ->icon(Heroicon::OutlinedArrowsPointingIn)
                    ->url(fn (array $record) => PatientResource::getUrl('view', [
                        'record' => $record['patient_id'],
                        'action' => 'merge',
                        'actionArguments' => ['duplicate' => $record['other_id']],
                    ])),
                Action::make('notDuplicate')
                    ->label('Nije duplikat')
                    ->icon(Heroicon::OutlinedHandThumbUp)
                    ->color('gray')
                    ->requiresConfirmation()
                    ->modalHeading('Označi da ovo nisu iste osobe?')
                    ->action(function (array $record) {
                        app(DuplicateFinder::class)->markNotDuplicate(
                            Patient::query()->findOrFail($record['patient_id']),
                            Patient::query()->findOrFail($record['other_id']),
                            auth()->user(),
                        );

                        Notification::make()->success()->title('Par je označen.')->send();
                    }),
            ])
            ->emptyStateHeading('Nema mogućih duplikata')
            ->paginated(false);
    }
}
