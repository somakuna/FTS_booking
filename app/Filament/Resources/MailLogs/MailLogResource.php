<?php

namespace App\Filament\Resources\MailLogs;

use App\Enums\MailEvent;
use App\Enums\MailStatus;
use App\Filament\Resources\Appointments\AppointmentResource;
use App\Filament\Resources\MailLogs\Pages\ListMailLogs;
use App\Models\MailLog;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Read-only mail log (docs/06-admin.md → Postavke).
 */
class MailLogResource extends Resource
{
    protected static ?string $model = MailLog::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedInboxStack;

    protected static string|UnitEnum|null $navigationGroup = 'Postavke';

    protected static ?int $navigationSort = 40;

    protected static ?string $modelLabel = 'poslani mail';

    protected static ?string $pluralModelLabel = 'mail log';

    protected static ?string $navigationLabel = 'Mail log';

    protected static ?string $slug = 'mail-log';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return self::baseTable($table)
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['patient', 'user']))
            ->columns([
                ...self::columns(),
                TextColumn::make('to')
                    ->label('Za')
                    ->state(fn (MailLog $record) => $record->user?->name ?? $record->patient?->full_name)
                    ->description(fn (MailLog $record) => $record->recipient_email),
            ]);
    }

    /**
     * Shared by the relation managers on patients and appointments.
     */
    public static function baseTable(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('status')->label('Status')->options(MailStatus::class),
                SelectFilter::make('event')->label('Vrsta')->options(MailEvent::class),
            ])
            ->recordUrl(fn (MailLog $record) => $record->appointment_id
                ? AppointmentResource::getUrl('view', ['record' => $record->appointment_id])
                : null);
    }

    /**
     * @return list<TextColumn>
     */
    public static function columns(): array
    {
        return [
            TextColumn::make('created_at')->label('Vrijeme')->dateTime()->sortable(),
            TextColumn::make('event')->label('Vrsta')->badge()->color('gray'),
            TextColumn::make('subject')->label('Naslov')->placeholder('—')->wrap(),
            TextColumn::make('status')
                ->label('Status')
                ->badge()
                ->description(fn (MailLog $record) => $record->error),
        ];
    }

    public static function getPages(): array
    {
        return ['index' => ListMailLogs::route('/')];
    }
}
