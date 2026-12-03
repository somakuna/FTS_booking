<?php

namespace App\Services\Mail;

use App\Enums\MailEvent;
use App\Enums\MailStatus;
use App\Mail\TemplateMail;
use App\Models\Appointment;
use App\Models\EmailTemplate;
use App\Models\MailLog;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

/**
 * Sends appointment mails (docs/08-emailovi.md → Slanje): picks the
 * template, renders it, writes the mail log and queues the mail. Without
 * an active template or an address the mail is logged as `skipped`.
 */
final class AppointmentMailer
{
    public function __construct(
        private TemplateResolver $resolver,
        private TemplateRenderer $renderer,
        private IcsCalendar $ics,
    ) {}

    /**
     * @param  array<string, string|null>  $extra  extra variables (links)
     */
    public function toPatient(MailEvent $event, Appointment $appointment, array $extra = [], ?EmailTemplate $template = null): MailLog
    {
        $appointment->loadMissing(['patient', 'service', 'location', 'user']);
        $template ??= $this->resolver->resolve($event, $appointment->service_id, $appointment->location_id);
        $patient = $appointment->patient;
        $address = $patient && ! $patient->isAnonymized() ? $patient->email : null;

        return $this->send($event, $template, $address, $appointment, $extra, [
            'appointment_id' => $appointment->id,
            'patient_id' => $appointment->patient_id,
        ]);
    }

    /**
     * @param  array<string, string|null>  $extra
     */
    public function toStaff(MailEvent $event, Appointment $appointment, User $user, array $extra = []): MailLog
    {
        $appointment->loadMissing(['patient', 'service', 'location', 'user']);
        $template = $this->resolver->resolve($event, $appointment->service_id, $appointment->location_id);

        return $this->send($event, $template, $user->is_active ? $user->email : null, $appointment, $extra, [
            'appointment_id' => $appointment->id,
            'user_id' => $user->id,
        ]);
    }

    /**
     * Daily agenda: no single appointment, {agenda} is prepared by the caller.
     */
    public function dailyAgenda(User $user, string $date, string $agendaMarkdown): MailLog
    {
        $template = $this->resolver->resolve(MailEvent::DailyAgenda);

        return $this->send(MailEvent::DailyAgenda, $template, $user->email, null, [
            'agenda' => $agendaMarkdown,
            'datum' => $date,
        ], ['user_id' => $user->id]);
    }

    /**
     * "Pošalji testni mail": the template on a sample appointment, to the
     * signed-in user. Logged like any other mail.
     */
    public function test(EmailTemplate $template, User $to, ?Appointment $sample): MailLog
    {
        $sample?->loadMissing(['patient', 'service', 'location', 'user']);

        return $this->send($template->event, $template, $to->email, $sample, [
            'link_potvrda_rezervacije' => url('/potvrda/primjer'),
            'agenda' => "| Vrijeme | Pacijent | Usluga |\n|---|---|---|\n| 09:00 | Horvat M. | Primjer |",
        ], ['user_id' => $to->id]);
    }

    /**
     * @param  array<string, string|null>  $extra
     * @param  array<string, int|null>  $links  mail log foreign keys
     */
    private function send(MailEvent $event, ?EmailTemplate $template, ?string $address, ?Appointment $appointment, array $extra, array $links): MailLog
    {
        $log = new MailLog([
            ...$links,
            'email_template_id' => $template?->id,
            'event' => $event,
            'recipient_email' => $address,
        ]);

        if (! $template || blank($address)) {
            $log->status = MailStatus::Skipped;
            $log->error = ! $template ? 'Nema aktivnog predloška.' : 'Primatelj nema email adresu.';
            $log->save();

            return $log;
        }

        $rendered = $this->renderer->render(
            $template->subject,
            $template->body_markdown,
            $this->renderer->variablesFor($appointment, $extra),
        );

        $log->subject = $rendered->subject;
        $log->status = MailStatus::Queued;
        $log->save();

        Mail::to($address)->queue(new TemplateMail(
            $log->id,
            $rendered->subject,
            $rendered->html,
            $rendered->text,
            $appointment && $event->hasCalendarFile() ? $this->ics->forAppointment($appointment) : null,
        ));

        return $log;
    }
}
