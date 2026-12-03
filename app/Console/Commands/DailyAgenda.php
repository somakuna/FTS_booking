<?php

namespace App\Console\Commands;

use App\Enums\AppointmentStatus;
use App\Enums\MailEvent;
use App\Models\Appointment;
use App\Models\User;
use App\Services\Mail\AppointmentMailer;
use App\Services\Mail\TemplateRenderer;
use App\Settings\BookingSettings;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;

/**
 * Morning mail with the day's appointments (docs/08-emailovi.md →
 * daily_agenda) to staff with notify_daily_agenda. Runs every 5 minutes and
 * sends once a day after BookingSettings::daily_agenda_time, so a missed
 * run is caught up; nothing is sent on a day without appointments.
 */
#[Signature('booking:daily-agenda')]
#[Description('Šalje djelatnicima jutarnji raspored termina')]
class DailyAgenda extends Command
{
    public function handle(AppointmentMailer $mailer, BookingSettings $settings): int
    {
        $tz = config('booking.timezone');
        $now = CarbonImmutable::now($tz);
        [$hour, $minute] = array_map('intval', explode(':', $settings->daily_agenda_time));

        if ($now->lt($now->setTime($hour, $minute))) {
            return self::SUCCESS;
        }

        $dayStart = $now->startOfDay();
        $sent = 0;

        $users = User::query()
            ->where('is_active', true)
            ->where('notify_daily_agenda', true)
            ->whereDoesntHave('mailLogs', fn ($q) => $q
                ->where('event', MailEvent::DailyAgenda->value)
                ->where('created_at', '>=', $dayStart->utc()->format('Y-m-d H:i:s')))
            ->get();

        $appointments = Appointment::query()
            ->with(['patient', 'service', 'location'])
            ->whereIn('user_id', $users->modelKeys())
            ->whereNotIn('status', [AppointmentStatus::Cancelled->value, AppointmentStatus::Expired->value])
            ->where('starts_at', '>=', $dayStart->utc()->format('Y-m-d H:i:s'))
            ->where('starts_at', '<', $dayStart->addDay()->utc()->format('Y-m-d H:i:s'))
            ->orderBy('starts_at')
            ->get()
            ->groupBy('user_id');

        foreach ($users as $user) {
            $mine = $appointments->get($user->id);

            if (! $mine || $mine->isEmpty()) {
                continue;
            }

            $mailer->dailyAgenda($user, $now->format('d.m.Y.'), self::agendaTable($mine, $tz));
            $sent++;
        }

        $this->info("Rasporeda: {$sent}");

        return self::SUCCESS;
    }

    /**
     * Markdown table; every value escaped (TemplateRenderer treats {agenda}
     * as ready-made markdown).
     *
     * @param  Collection<int, Appointment>  $appointments
     */
    public static function agendaTable(Collection $appointments, string $tz): string
    {
        $cell = fn (?string $v) => str_replace('|', '\|', TemplateRenderer::escape((string) $v));

        $rows = $appointments->map(fn (Appointment $a) => '| '.implode(' | ', [
            $a->starts_at->setTimezone($tz)->format('H:i'),
            $cell($a->patient?->isAnonymized() ? 'Pacijent' : trim($a->patient?->last_name.' '.mb_substr((string) $a->patient?->first_name, 0, 1).'.')),
            $cell($a->service?->name),
            $cell($a->location?->name),
            $cell($a->status->getLabel()),
        ]).' |');

        return "| Vrijeme | Pacijent | Usluga | Lokacija | Status |\n|---|---|---|---|---|\n".$rows->implode("\n");
    }
}
