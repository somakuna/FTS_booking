<?php

namespace App\Filament\Resources\ScheduleExceptions\Tables;

use App\Enums\ExceptionSource;
use App\Enums\ExceptionType;
use App\Filament\Support\LocationBadge;
use App\Models\ScheduleException;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ScheduleExceptionsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['user', 'location']))
            ->defaultSort('date_from')
            ->columns([
                TextColumn::make('date_from')
                    ->label('Od')
                    ->date()
                    ->sortable(),
                TextColumn::make('date_until')
                    ->label('Do')
                    ->date()
                    ->sortable(),
                TextColumn::make('hours')
                    ->label('Sati')
                    ->state(fn (ScheduleException $record) => $record->isWholeDay()
                        ? 'cijeli dan'
                        : substr($record->time_from, 0, 5).'–'.substr($record->time_until, 0, 5)),
                TextColumn::make('type')
                    ->label('Vrsta')
                    ->badge(),
                TextColumn::make('reason')
                    ->label('Razlog')
                    ->searchable()
                    ->wrap(),
                TextColumn::make('user.name')
                    ->label('Korisnik')
                    ->placeholder('Svi'),
                TextColumn::make('location.name')
                    ->label('Lokacija')
                    ->badge()
                    ->color(fn (ScheduleException $record) => LocationBadge::color($record->location))
                    ->placeholder('Sve'),
                TextColumn::make('source')
                    ->label('Izvor')
                    ->badge()
                    ->color('gray')
                    ->toggleable(),
            ])
            ->filters([
                Filter::make('upcoming')
                    ->label('Samo današnje i buduće')
                    ->default()
                    ->query(fn (Builder $query) => $query->where('date_until', '>=', now(config('booking.timezone'))->toDateString())),
                SelectFilter::make('type')
                    ->label('Vrsta')
                    ->options(ExceptionType::class),
                SelectFilter::make('source')
                    ->label('Izvor')
                    ->options(ExceptionSource::class),
                SelectFilter::make('user')
                    ->label('Korisnik')
                    ->relationship('user', 'name')
                    ->preload(),
                SelectFilter::make('location')
                    ->label('Lokacija')
                    ->relationship('location', 'name')
                    ->preload(),
                TrashedFilter::make(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
                RestoreAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                    RestoreBulkAction::make(),
                ]),
            ]);
    }
}
