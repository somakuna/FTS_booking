<?php

namespace App\Filament\Resources\Services\Tables;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Tables\Columns\ColorColumn;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;

class ServicesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('sort')
            ->reorderable('sort')
            ->columns([
                ColorColumn::make('color')
                    ->label(''),
                TextColumn::make('name')
                    ->label('Naziv')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('duration_minutes')
                    ->label('Trajanje')
                    ->suffix(' min')
                    ->sortable(),
                TextColumn::make('locations.name')
                    ->label('Lokacije')
                    ->badge(),
                TextColumn::make('users_count')
                    ->label('Osoblje')
                    ->counts('users'),
                IconColumn::make('is_active')
                    ->label('Aktivna')
                    ->boolean(),
                IconColumn::make('online_booking_enabled')
                    ->label('Online')
                    ->tooltip(fn ($record) => $record->online_booking_enabled ? 'Pacijenti se naručuju i online.' : 'Samo ručni unos osoblja.')
                    ->boolean(),
            ])
            ->filters([
                TrashedFilter::make(),
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                    RestoreBulkAction::make(),
                ]),
            ]);
    }
}
