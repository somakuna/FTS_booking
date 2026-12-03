<?php

namespace App\Filament\Resources\WorkSchedules\Tables;

use App\Enums\Weekday;
use App\Filament\Resources\WorkSchedules\WorkScheduleResource;
use App\Models\WorkSchedule;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class WorkSchedulesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['user', 'location']))
            ->defaultGroup(Group::make('user.name')->label('Korisnik'))
            ->defaultSort(fn (Builder $query) => $query->orderBy('weekday')->orderBy('starts_at'))
            ->columns([
                TextColumn::make('weekday')
                    ->label('Dan')
                    ->sortable(),
                TextColumn::make('starts_at')
                    ->label('Od')
                    ->formatStateUsing(fn (string $state) => substr($state, 0, 5)),
                TextColumn::make('ends_at')
                    ->label('Do')
                    ->formatStateUsing(fn (string $state) => substr($state, 0, 5)),
                TextColumn::make('location.name')
                    ->label('Lokacija')
                    ->badge()
                    ->color('gray'),
                TextColumn::make('valid_from')
                    ->label('Vrijedi od')
                    ->date()
                    ->placeholder('—'),
                TextColumn::make('valid_until')
                    ->label('Vrijedi do')
                    ->date()
                    ->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('user')
                    ->label('Korisnik')
                    ->relationship('user', 'name')
                    ->preload(),
                SelectFilter::make('location')
                    ->label('Lokacija')
                    ->relationship('location', 'name')
                    ->preload(),
                SelectFilter::make('weekday')
                    ->label('Dan')
                    ->options(Weekday::class),
                Filter::make('current')
                    ->label('Samo trenutno važeći i budući')
                    ->default()
                    ->query(fn (Builder $query) => $query->where(
                        fn (Builder $q) => $q->whereNull('valid_until')->orWhere('valid_until', '>=', now(config('booking.timezone'))->toDateString())
                    )),
            ])
            ->recordActions([
                Action::make('weekly')
                    ->label('Tjedni')
                    ->tooltip('Uredi cijeli tjedan ovog djelatnika')
                    ->icon(Heroicon::OutlinedCalendarDays)
                    ->color('gray')
                    ->url(fn (WorkSchedule $record) => WorkScheduleResource::getUrl('weekly', ['user' => $record->user_id])),
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
