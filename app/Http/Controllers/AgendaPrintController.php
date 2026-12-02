<?php

namespace App\Http\Controllers;

use App\Filament\Pages\Agenda;
use App\Models\Appointment;
use App\Settings\ClinicSettings;
use App\Support\AppointmentFilters;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * /admin/agenda/print — printable agenda (behind the admin login).
 * Query: AppointmentFilters keys; without dates it is today.
 */
class AgendaPrintController extends Controller
{
    public function __invoke(Request $request, ClinicSettings $clinic): Response
    {
        $tz = config('booking.timezone');
        $filters = AppointmentFilters::clean($request->query());
        $filters['from'] ??= CarbonImmutable::now($tz)->toDateString();
        $filters['until'] ??= $filters['from'];

        $days = AppointmentFilters::apply(
            Appointment::query()->with(['patient', 'service', 'location', 'user'])->orderBy('starts_at'),
            $filters,
        )
            ->get()
            ->groupBy(fn (Appointment $a) => $a->starts_at->setTimezone($tz)->toDateString())
            ->mapWithKeys(fn ($appointments, string $date) => [
                Agenda::dayTitle(CarbonImmutable::parse($date, $tz)) => $appointments,
            ]);

        return response()
            ->view('agenda.print', [
                'clinic' => $clinic->name,
                'from' => CarbonImmutable::parse($filters['from'], $tz),
                'until' => CarbonImmutable::parse($filters['until'], $tz),
                'days' => $days,
                'tz' => $tz,
            ])
            // Patient data: not for shared caches or the browser history cache.
            ->header('Cache-Control', 'no-store, private');
    }
}
