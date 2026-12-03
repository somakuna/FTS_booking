<?php

namespace App\Filament\Resources\ScheduleExceptions;

use App\Filament\Resources\ScheduleExceptions\Pages\CreateScheduleException;
use App\Filament\Resources\ScheduleExceptions\Pages\EditScheduleException;
use App\Filament\Resources\ScheduleExceptions\Pages\ListScheduleExceptions;
use App\Filament\Resources\ScheduleExceptions\Schemas\ScheduleExceptionForm;
use App\Filament\Resources\ScheduleExceptions\Tables\ScheduleExceptionsTable;
use App\Models\ScheduleException;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use UnitEnum;

class ScheduleExceptionResource extends Resource
{
    protected static ?string $model = ScheduleException::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static string|UnitEnum|null $navigationGroup = 'Postavke';

    protected static ?int $navigationSort = 20;

    protected static ?string $navigationLabel = 'Neradni dani i iznimke';

    protected static ?string $modelLabel = 'iznimka';

    protected static ?string $pluralModelLabel = 'neradni dani i iznimke';

    protected static ?string $recordTitleAttribute = 'reason';

    protected static ?string $slug = 'iznimke';

    public static function form(Schema $schema): Schema
    {
        return ScheduleExceptionForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ScheduleExceptionsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListScheduleExceptions::route('/'),
            'create' => CreateScheduleException::route('/create'),
            'edit' => EditScheduleException::route('/{record}/edit'),
        ];
    }

    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return parent::getRecordRouteBindingEloquentQuery()
            ->withoutGlobalScopes([
                SoftDeletingScope::class,
            ]);
    }
}
