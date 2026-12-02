<?php

namespace App\Filament\Widgets;

use App\Enums\AppointmentStatus;
use App\Filament\Actions\AppointmentActions;
use App\Filament\Resources\Appointments\AppointmentResource;
use App\Models\Appointment;
use Carbon\CarbonImmutable;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

/**
 * Tomorrow's appointments (all staff) where the patient has not confirmed
 * yet — to call them.
 */
class TomorrowUnconfirmed extends TableWidget
{
    protected static ?int $sort = 3;

    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        $tomorrow = CarbonImmutable::now(config('booking.timezone'))->startOfDay()->addDay();

        return $table
            ->heading('Sutra — nisu potvrdili dolazak')
            ->query(fn () => MyDayStats::between($tomorrow, $tomorrow->addDay())
                ->with(['patient', 'service', 'user'])
                ->where('status', AppointmentStatus::Booked->value))
            ->defaultSort('starts_at')
            ->columns([
                TextColumn::make('starts_at')->label('Vrijeme')->dateTime('H:i'),
                TextColumn::make('patient.full_name')->label('Pacijent'),
                TextColumn::make('patient.phone')->label('Telefon')->placeholder('—'),
                TextColumn::make('service.name')->label('Usluga'),
                TextColumn::make('user.name')->label('Djelatnik'),
            ])
            ->recordUrl(fn (Appointment $record) => AppointmentResource::getUrl('view', ['record' => $record]))
            ->recordActions([AppointmentActions::confirm()])
            ->paginated([10, 25, 50])
            ->emptyStateHeading('Svi sutrašnji pacijenti su potvrdili dolazak');
    }
}
