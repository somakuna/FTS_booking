<?php

namespace App\Filament\Resources\WorkSchedules\Tables;

use App\Enums\Weekday;
use App\Filament\Resources\WorkSchedules\WorkScheduleResource;
use App\Filament\Support\LocationBadge;
use App\Models\User;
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
use Illuminate\Support\HtmlString;

class WorkSchedulesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['user', 'location']))
            ->defaultGroup(Group::make('user.name')
                ->label('Korisnik')
                ->getTitleFromRecordUsing(fn (WorkSchedule $record) => self::userTitle($record->user)))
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
                    ->color(fn (WorkSchedule $record) => LocationBadge::color($record->location)),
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

    /** Group heading in the staff member's calendar colour (user request 03.12.2026.). */
    public static function userTitle(?User $user): HtmlString
    {
        $name = e($user?->name ?? '');
        $color = $user?->color;

        if (! is_string($color) || ! preg_match('/^#[0-9a-fA-F]{3,8}$/', $color)) {
            return new HtmlString($name);
        }

        return new HtmlString(
            '<span style="display:inline-block;width:0.75rem;height:0.75rem;border-radius:0.2rem;margin-inline-end:0.3rem;vertical-align:-0.05rem;background:'.$color.'"></span>'
            .'<span style="color:'.$color.'">'.$name.'</span>'
        );
    }
}
