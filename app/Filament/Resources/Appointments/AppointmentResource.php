<?php

namespace App\Filament\Resources\Appointments;

use App\Filament\RelationManagers\CommentsRelationManager;
use App\Filament\RelationManagers\MailLogsRelationManager;
use App\Filament\Resources\Appointments\Pages\BookAppointment;
use App\Filament\Resources\Appointments\Pages\ListAppointments;
use App\Filament\Resources\Appointments\Pages\ViewAppointment;
use App\Filament\Resources\Appointments\Schemas\AppointmentBookingForm;
use App\Filament\Resources\Appointments\Schemas\AppointmentInfolist;
use App\Filament\Resources\Appointments\Tables\AppointmentsTable;
use App\Models\Appointment;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * Appointments are created via CreateAppointment and changed only through
 * the actions in App\Filament\Actions\AppointmentActions — there is no edit
 * form (CLAUDE.md rules 4 and 5).
 */
class AppointmentResource extends Resource
{
    protected static ?string $model = Appointment::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQueueList;

    protected static string|UnitEnum|null $navigationGroup = 'Rad';

    protected static ?int $navigationSort = 40;

    protected static ?string $modelLabel = 'termin';

    protected static ?string $pluralModelLabel = 'termini';

    protected static ?string $slug = 'termini';

    protected static bool $isGloballySearchable = false;

    public static function form(Schema $schema): Schema
    {
        return $schema->components(AppointmentBookingForm::components())->columns(1);
    }

    public static function infolist(Schema $schema): Schema
    {
        return AppointmentInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return AppointmentsTable::configure($table);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['patient', 'service', 'location', 'user', 'tags']);
    }

    public static function getRelations(): array
    {
        return [
            CommentsRelationManager::class,
            MailLogsRelationManager::class,
        ];
    }

    public static function getRecordTitle(?Model $record): string
    {
        /** @var ?Appointment $record */
        return $record
            ? $record->starts_at->setTimezone(config('booking.timezone'))->format('d.m.Y. H:i').' · '.$record->service?->name
            : 'Termin';
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAppointments::route('/'),
            'create' => BookAppointment::route('/novi'),
            'view' => ViewAppointment::route('/{record}'),
        ];
    }
}
