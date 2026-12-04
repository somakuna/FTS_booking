<?php

namespace App\Filament\Widgets;

use App\Enums\AppointmentStatus;
use App\Filament\Actions\AppointmentActions;
use App\Filament\Resources\Appointments\AppointmentResource;
use App\Filament\Support\LocationBadge;
use App\Models\Appointment;
use Carbon\CarbonImmutable;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

/**
 * Today's appointments of the signed-in user with Došao / Završen /
 * Nije došao buttons.
 */
class MyTodayAppointments extends TableWidget
{
    protected static ?int $sort = 2;

    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        $tz = config('booking.timezone');
        $today = CarbonImmutable::now($tz)->startOfDay();
        $cancelled = [AppointmentStatus::Cancelled->value, AppointmentStatus::Expired->value];

        return $table
            ->heading('Moji termini danas')
            ->query(fn () => MyDayStats::between($today, $today->addDay())
                ->with(['patient', 'service', 'location', 'tags'])
                ->where('user_id', auth()->id())
                ->whereNotIn('status', $cancelled))
            ->defaultSort('starts_at')
            ->columns([
                TextColumn::make('starts_at')->label('Vrijeme')->dateTime('H:i'),
                TextColumn::make('patient.full_name')
                    ->label('Pacijent')
                    ->description(fn (Appointment $record) => $record->patient?->phone),
                TextColumn::make('service.name')->label('Usluga'),
                TextColumn::make('location.name')->label('Lokacija')->badge()->color(fn (Appointment $record) => LocationBadge::color($record->location)),
                TextColumn::make('status')->label('Status')->badge(),
            ])
            ->recordUrl(fn (Appointment $record) => AppointmentResource::getUrl('view', ['record' => $record]))
            ->recordActions(AppointmentActions::quick())
            ->paginated(false)
            ->emptyStateHeading('Danas nemate termina');
    }
}
