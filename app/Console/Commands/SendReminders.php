<?php

namespace App\Console\Commands;

use App\Enums\AppointmentStatus;
use App\Enums\MailEvent;
use App\Models\Appointment;
use App\Services\Mail\AppointmentMailer;
use App\Services\Mail\TemplateResolver;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Reminders (docs/08-emailovi.md → Podsjetnici), every 5 minutes. Each
 * active reminder template is one reminder `offset_minutes` before the
 * start. A row in sent_reminders is written before the mail is queued, so
 * the unique key prevents a second mail even when two runs overlap.
 */
#[Signature('booking:send-reminders')]
#[Description('Šalje podsjetnike pacijentima prema aktivnim predlošcima')]
class SendReminders extends Command
{
    public function handle(TemplateResolver $resolver, AppointmentMailer $mailer): int
    {
        $now = CarbonImmutable::now();
        $sent = 0;

        foreach ($resolver->reminderOffsets() as $offset) {
            Appointment::query()
                ->with(['patient', 'service', 'location', 'user'])
                ->whereIn('status', [AppointmentStatus::Booked->value, AppointmentStatus::PatientConfirmed->value])
                ->where('starts_at', '>', $now->utc()->format('Y-m-d H:i:s'))
                ->where('starts_at', '<=', $now->addMinutes($offset)->utc()->format('Y-m-d H:i:s'))
                ->lazyById(100)
                // Booked after the reminder time: this reminder is not sent.
                ->filter(fn (Appointment $a) => $a->created_at->lt($a->starts_at->subMinutes($offset)))
                ->each(function (Appointment $appointment) use ($resolver, $mailer, $offset, &$sent) {
                    $template = $resolver->resolve(MailEvent::Reminder, $appointment->service_id, $appointment->location_id, $offset);

                    if (! $template) {
                        return;
                    }

                    $claimed = DB::table('sent_reminders')->insertOrIgnore([
                        'appointment_id' => $appointment->id,
                        'email_template_id' => $template->id,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);

                    if ($claimed === 0) {
                        return; // already sent
                    }

                    $mailer->toPatient(MailEvent::Reminder, $appointment, template: $template);
                    $sent++;
                });
        }

        $this->info("Podsjetnika: {$sent}");

        return self::SUCCESS;
    }
}
