<?php

namespace App\Services\Calendar;

use App\Enums\AppointmentStatus;
use App\Filament\Resources\Appointments\AppointmentResource;
use App\Models\Appointment;
use App\Models\User;
use App\Services\Mail\IcsCalendar;
use App\Settings\ClinicSettings;
use Carbon\CarbonImmutable;

/**
 * Calendar subscription of one staff member (docs/06-admin.md → Pretplata
 * na kalendar). Google/Apple fetch it from their servers, so it carries NO
 * patient data: only service, location, time and a link into the admin.
 */
final class StaffCalendarFeed
{
    public const DAYS_BACK = 30;

    public const DAYS_AHEAD = 90;

    public function __construct(private ClinicSettings $clinic) {}

    public function forUser(User $user, ?CarbonImmutable $now = null): string
    {
        $now ??= CarbonImmutable::now();
        $host = parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'localhost';

        $appointments = Appointment::query()
            ->with(['service', 'location'])
            ->where('user_id', $user->id)
            ->whereNotIn('status', [AppointmentStatus::Cancelled->value, AppointmentStatus::Expired->value])
            ->where('starts_at', '>=', $now->subDays(self::DAYS_BACK)->utc()->format('Y-m-d H:i:s'))
            ->where('starts_at', '<', $now->addDays(self::DAYS_AHEAD)->utc()->format('Y-m-d H:i:s'))
            ->orderBy('starts_at')
            ->get();

        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//FTS Booking//HR',
            'CALSCALE:GREGORIAN',
            'METHOD:PUBLISH',
            'X-WR-CALNAME:'.IcsCalendar::text($this->clinic->name.' – termini'),
            'X-WR-TIMEZONE:'.config('booking.timezone'),
            // Hints only; Google refreshes on its own schedule (hours).
            'REFRESH-INTERVAL;VALUE=DURATION:PT15M',
            'X-PUBLISHED-TTL:PT15M',
        ];

        foreach ($appointments as $appointment) {
            array_push($lines, ...$this->event($appointment, $host, $now));
        }

        $lines[] = 'END:VCALENDAR';

        return implode("\r\n", array_map(IcsCalendar::fold(...), $lines))."\r\n";
    }

    /**
     * @return list<string>
     */
    private function event(Appointment $appointment, string $host, CarbonImmutable $now): array
    {
        $location = $appointment->location;
        $pending = $appointment->status === AppointmentStatus::PendingVerification;
        $url = AppointmentResource::getUrl('view', ['record' => $appointment], panel: 'admin');
        $summary = collect([$appointment->service?->name, $location?->name])->filter()->implode(' · ')
            .($pending ? ' (čeka potvrdu)' : '');

        return [
            'BEGIN:VEVENT',
            // Not the patient's UID (mail .ics): a different calendar.
            'UID:staff-appointment-'.$appointment->id.'@'.$host,
            'SEQUENCE:'.($appointment->updated_at?->getTimestamp() ?? 0),
            'DTSTAMP:'.IcsCalendar::utc($now),
            'LAST-MODIFIED:'.IcsCalendar::utc($appointment->updated_at ?? $now),
            'DTSTART:'.IcsCalendar::utc($appointment->starts_at),
            'DTEND:'.IcsCalendar::utc($appointment->ends_at),
            'SUMMARY:'.IcsCalendar::text($summary),
            'LOCATION:'.IcsCalendar::text(trim($location?->name.', '.$location?->address, ', ')),
            'DESCRIPTION:'.IcsCalendar::text("Status: {$appointment->status->getLabel()}\nOtvori u adminu: {$url}"),
            'URL:'.$url,
            'STATUS:'.($pending ? 'TENTATIVE' : 'CONFIRMED'),
            'END:VEVENT',
        ];
    }
}
