<?php

namespace App\Support;

use App\Models\Appointment;
use App\Models\Tag;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * CSV export of the appointments table (current filters and sort).
 * Excel-friendly: UTF-8 BOM and ";" as separator. The file name has no
 * patient data; the export itself is recorded in the activity log
 * (count only).
 */
final class AppointmentCsv
{
    public const HEADER = ['Datum', 'Vrijeme', 'Pacijent', 'Telefon', 'Email', 'Usluga', 'Lokacija', 'Djelatnik', 'Status', 'Izvor', 'Tagovi', 'Izvan pravila'];

    /**
     * @param  Builder<Appointment>  $query
     */
    public static function download(Builder $query, ?User $by): StreamedResponse
    {
        $count = (clone $query)->count();

        activity('export')
            ->causedBy($by)
            ->withProperties(['rows' => $count])
            ->log('appointments_csv');

        $name = 'termini-'.CarbonImmutable::now(config('booking.timezone'))->format('Y-m-d-His').'.csv';

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            self::write($out, $query);
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @param  resource  $out
     * @param  Builder<Appointment>  $query
     */
    public static function write($out, Builder $query): void
    {
        $tz = config('booking.timezone');

        fputcsv($out, self::HEADER, ';', escape: '');

        $query->with(['patient', 'service', 'location', 'user', 'tags'])
            ->lazy(200)
            ->each(function (Appointment $a) use ($out, $tz) {
                $start = $a->starts_at->setTimezone($tz);

                fputcsv($out, array_map(self::cell(...), [
                    $start->format('d.m.Y.'),
                    $start->format('H:i'),
                    $a->patient?->full_name,
                    $a->patient?->phone,
                    $a->patient?->email,
                    $a->service?->name,
                    $a->location?->name,
                    $a->user?->name,
                    $a->status->getLabel(),
                    $a->source->getLabel(),
                    $a->tags->where('type', Tag::TYPE_APPOINTMENT)->pluck('name')->implode(', '),
                    $a->outside_policy ? 'da' : '',
                ]), ';', escape: '');
            });
    }

    /**
     * Guards against formula injection: names come from the public form.
     */
    public static function cell(mixed $value): string
    {
        $value = (string) $value;

        return preg_match('/^[=+\-@\t\r]/', $value) ? "'".$value : $value;
    }
}
