<?php

namespace App\Filament\Resources\Patients\Tables;

use App\Filament\Support\Tags;
use App\Models\Patient;
use App\Models\Tag;
use App\Services\Patients\PatientSearch;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Note: Filament injects closure arguments by name — query closures must
 * name the parameter `$query`.
 */
class PatientsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            // Encrypted names cannot be sorted in SQL: newest first.
            ->defaultSort('id', 'desc')
            ->searchable()
            ->searchPlaceholder('Ime i prezime, telefon, email, datum rođenja')
            ->searchUsing(fn (Builder $query, string $search) => $query->whereKey(app(PatientSearch::class)->ids($search, 200)))
            ->modifyQueryUsing(fn (Builder $query) => $query->with('tags')->withCount('appointments'))
            ->columns([
                TextColumn::make('full_name')
                    ->label('Pacijent'),
                TextColumn::make('date_of_birth')
                    ->label('Datum rođenja')
                    ->formatStateUsing(fn (Patient $record) => $record->dateOfBirthAsDate()?->format('d.m.Y.'))
                    ->placeholder('—'),
                TextColumn::make('phone')
                    ->label('Telefon')
                    ->placeholder('—'),
                TextColumn::make('email')
                    ->label('Email')
                    ->placeholder('—')
                    ->toggleable(),
                Tags::column(Tag::TYPE_PATIENT),
                TextColumn::make('appointments_count')
                    ->label('Termina')
                    ->sortable(),
                TextColumn::make('last_activity_at')
                    ->label('Zadnja aktivnost')
                    ->dateTime('d.m.Y.')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tags::filter(Tag::TYPE_PATIENT),
                TernaryFilter::make('anonymized')
                    ->label('Anonimizirani')
                    ->placeholder('Bez anonimiziranih')
                    ->trueLabel('Samo anonimizirani')
                    ->falseLabel('Svi')
                    ->queries(
                        true: fn (Builder $query) => $query->whereNotNull('anonymized_at'),
                        false: fn (Builder $query) => $query,
                        blank: fn (Builder $query) => $query->whereNull('anonymized_at'),
                    ),
            ])
            ->recordActions([
                ViewAction::make()->iconButton(),
                EditAction::make()->iconButton(),
            ]);
    }
}
