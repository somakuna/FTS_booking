<?php

namespace App\Filament\Resources\Patients\RelationManagers;

use App\Enums\AppointmentStatus;
use App\Filament\Actions\AppointmentActions;
use App\Filament\Resources\Appointments\AppointmentResource;
use App\Filament\Resources\Appointments\Tables\AppointmentsTable;
use App\Models\Appointment;
use Filament\Actions\ViewAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Patient's appointments: upcoming / past / cancelled and no-shows.
 * Filament injects closure arguments by name: keep `$query`.
 */
class AppointmentsRelationManager extends RelationManager
{
    protected static string $relationship = 'appointments';

    protected static ?string $title = 'Termini';

    protected static ?string $modelLabel = 'termin';

    protected static ?string $pluralModelLabel = 'termini';

    public function isReadOnly(): bool
    {
        return false;
    }

    public function getTabs(): array
    {
        $now = now()->utc()->format('Y-m-d H:i:s');
        $inactive = [AppointmentStatus::Cancelled->value, AppointmentStatus::Expired->value, AppointmentStatus::NoShow->value];

        return [
            'upcoming' => Tab::make('Nadolazeći')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('starts_at', '>=', $now)->whereNotIn('status', $inactive)->reorder('starts_at')),
            'past' => Tab::make('Prošli')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('starts_at', '<', $now)->whereNotIn('status', $inactive)),
            'cancelled' => Tab::make('Otkazani i nedolasci')
                ->modifyQueryUsing(fn (Builder $query) => $query->whereIn('status', $inactive)),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('starts_at', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['patient', 'service', 'location', 'user', 'tags']))
            ->columns(AppointmentsTable::columns(withPatient: false))
            ->recordUrl(fn (Appointment $record) => AppointmentResource::getUrl('view', ['record' => $record]))
            ->recordActions([
                ViewAction::make()->url(fn (Appointment $record) => AppointmentResource::getUrl('view', ['record' => $record]))->iconButton(),
                AppointmentActions::group(),
            ]);
    }
}
