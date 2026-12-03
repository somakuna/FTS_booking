<?php

namespace App\Services\Mail;

use App\Models\Appointment;
use App\Settings\ClinicSettings;
use Carbon\CarbonImmutable;

/**
 * .ics attachment for "booked" / "moved" mails (docs/08-emailovi.md).
 * No patient name in it: only service, place and time.
 */
final class IcsCalendar
{
    public function __construct(private ClinicSettings $clinic) {}

    public function forAppointment(Appointment $appointment, ?CarbonImmutable $now = null): string
    {
        $location = $appointment->location;
        $host = parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'localhost';

        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//FTS Booking//HR',
            'CALSCALE:GREGORIAN',
            'METHOD:PUBLISH',
            'BEGIN:VEVENT',
            'UID:appointment-'.$appointment->id.'@'.$host,
            // A higher sequence replaces the event when the appointment is moved.
            'SEQUENCE:'.($appointment->updated_at?->getTimestamp() ?? 0),
            'DTSTAMP:'.self::utc($now ?? CarbonImmutable::now()),
            'DTSTART:'.self::utc($appointment->starts_at),
            'DTEND:'.self::utc($appointment->ends_at),
            'SUMMARY:'.self::text(trim($appointment->service?->name.' – '.$this->clinic->name, ' –')),
            'LOCATION:'.self::text(trim($location?->name.', '.$location?->address, ', ')),
            'DESCRIPTION:'.self::text(trim(collect([
                $location?->phone ? 'Telefon: '.$location->phone : null,
                $appointment->manageUrl() ? 'Termin: '.$appointment->manageUrl() : null,
            ])->filter()->implode("\n"))),
            'END:VEVENT',
            'END:VCALENDAR',
        ];

        return implode("\r\n", array_map(self::fold(...), $lines))."\r\n";
    }

    private static function utc(CarbonImmutable $time): string
    {
        return $time->utc()->format('Ymd\THis\Z');
    }

    /** RFC 5545 text escaping. */
    private static function text(string $value): string
    {
        return str_replace(['\\', ';', ',', "\r\n", "\n"], ['\\\\', '\;', '\,', '\n', '\n'], $value);
    }

    /** Lines longer than 75 octets are folded. */
    private static function fold(string $line): string
    {
        if (strlen($line) <= 75) {
            return $line;
        }

        $out = '';
        $current = '';

        foreach (mb_str_split($line) as $char) {
            if (strlen($current.$char) > 74) {
                $out .= $current."\r\n ";
                $current = '';
            }
            $current .= $char;
        }

        return $out.$current;
    }
}
