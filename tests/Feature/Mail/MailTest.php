<?php

use App\Actions\Appointments\BookOnline;
use App\Actions\Appointments\CancelAppointment;
use App\Actions\Appointments\CreateAppointment;
use App\Actions\Appointments\MoveAppointment;
use App\Actions\Appointments\VerifyAppointment;
use App\Actions\Patients\AnonymizePatient;
use App\Enums\Actor;
use App\Enums\AppointmentSource;
use App\Enums\AppointmentStatus;
use App\Enums\MailEvent;
use App\Enums\MailStatus;
use App\Exceptions\SlotTakenException;
use App\Mail\TemplateMail;
use App\Models\Appointment;
use App\Models\EmailTemplate;
use App\Models\Location;
use App\Models\MailLog;
use App\Models\Patient;
use App\Models\Service;
use App\Models\User;
use App\Models\WorkSchedule;
use App\Services\Mail\AppointmentMailer;
use App\Services\Mail\IcsCalendar;
use App\Services\Mail\TemplateRenderer;
use App\Services\Mail\TemplateResolver;
use App\Settings\BookingSettings;
use App\Settings\ClinicSettings;
use Carbon\CarbonImmutable;
use Database\Seeders\EmailTemplateSeeder;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Mail\SentMessage;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mime\Email;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-02-22 08:00', 'Europe/Zagreb'));
    Mail::fake();

    $this->location = Location::factory()->create(['name' => 'Centar', 'address' => 'Ilica 1', 'phone' => '01 234 5678']);
    $this->service = Service::factory()->create(['name' => 'Prvi pregled', 'duration_minutes' => 30]);
    $this->ana = User::factory()->create(['name' => 'Ana', 'email' => 'ana@ustanova.hr', 'notify_new_booking' => true, 'notify_cancellation' => true]);
    $this->service->locations()->attach($this->location);
    $this->service->users()->attach($this->ana);
    WorkSchedule::factory()->create(['user_id' => $this->ana->id, 'location_id' => $this->location->id, 'starts_at' => '08:00', 'ends_at' => '12:00']);

    $this->patient = Patient::factory()->create(['first_name' => 'Marko', 'last_name' => 'Horvat', 'email' => 'marko@example.com']);
});

function mailAppointment(array $attributes = []): Appointment
{
    $created = app(CreateAppointment::class)(
        patient: test()->patient,
        service: test()->service,
        location: test()->location,
        start: CarbonImmutable::parse('2027-03-01 09:00', 'Europe/Zagreb'),
        source: AppointmentSource::Phone,
        user: test()->ana,
    );

    $created->appointment->forceFill($attributes)->saveQuietly();

    return $created->appointment->fresh();
}

/**
 * @return list<MailEvent>
 */
function loggedEvents(): array
{
    return MailLog::query()->orderBy('id')->get()->map(fn (MailLog $l) => $l->event)->all();
}

describe('TemplateRenderer', function () {
    it('escapes values and never runs Blade', function () {
        $r = app(TemplateRenderer::class)->render(
            'Termin {datum}',
            "Bok {ime}! {{ 1+1 }} @php echo 'x'; @endphp",
            ['ime' => '<script>alert(1)</script> *bold* [link](http://x)', 'datum' => '01.03.2027.'],
        );

        expect($r->html)->toContain('&lt;script&gt;')
            ->not->toContain('<script>')
            ->not->toContain('<strong>bold</strong>')
            ->not->toContain('href="http://x"')
            ->toContain('{{ 1+1 }}')
            ->toContain("@php echo 'x'; @endphp");
    });

    it('fills the template from the appointment and builds working links', function () {
        $a = mailAppointment();
        $renderer = app(TemplateRenderer::class);

        $r = $renderer->render('x', '{dan}, {datum} u {vrijeme} · {usluga} ({trajanje}) · {lokacija} · {lijecnik} · [Termin]({link_termin}) · {rok_otkazivanja}', $renderer->variablesFor($a));

        expect($r->text)->toContain('ponedjeljak, 01.03.2027. u 09:00 · Prvi pregled (30 min) · Centar · Ana')
            ->toContain('28.02.2027. 09:00')
            ->and($r->html)->toContain('href="'.$a->manageUrl().'"');
    });

    it('drops unknown variables when sending and keeps them in the preview', function () {
        $renderer = app(TemplateRenderer::class);

        expect($renderer->render('s', 'A {nepostoji} B', [])->text)->toBe('A  B')
            ->and($renderer->render('s', 'A {nepostoji} B', [], preview: true))
            ->text->toBe('A {nepostoji} B')
            ->unknownVariables->toBe(['nepostoji']);
    });

    it('says plainly that attendance must be confirmed: from when, now, or thanks (user request 11.12.2026.)', function () {
        app(BookingSettings::class)->fill(['confirm_window_hours' => 48])->save();
        $a = mailAppointment(); // now 22.02., appointment 01.03.2027. 09:00
        $renderer = app(TemplateRenderer::class);
        $render = fn () => $renderer->render('x', '{potvrda_dolaska}', $renderer->variablesFor($a->fresh()));

        expect($render()->html)->toContain('<strong>Važno: dolazak trebate potvrditi.</strong>')
            ->and($render()->text)->toContain('To ćete moći od 27.02.2027. u 09:00 na linku ispod, a tada ćemo vam poslati i podsjetnik.');

        $this->travelTo(CarbonImmutable::parse('2027-02-27 09:00', 'Europe/Zagreb'));
        expect($render()->text)->toContain('Važno: molimo potvrdite dolazak na linku ispod.');

        $a->transitionTo(AppointmentStatus::PatientConfirmed, Actor::Patient);
        expect($render()->text)->toBe('Dolazak ste već potvrdili, hvala.');
    });

    it('puts the confirmation notice into the default mails with the link, and updates untouched old templates', function () {
        $body = fn (string $name) => EmailTemplate::query()->where('name', $name)->value('body_markdown');

        foreach (['Termin rezerviran', 'Zakazana kontrola', 'Podsjetnik 48 h', 'Podsjetnik 24 h', 'Termin premješten'] as $name) {
            expect($body($name))->toContain('{potvrda_dolaska}')->toContain('({link_termin})');
        }

        $details = EmailTemplateSeeder::DETAILS;
        $footer = EmailTemplateSeeder::FOOTER;
        $oldBooked = "Poštovani/a {ime},\n\nvaš termin je rezerviran.\n\n{$details}\n\n{upute_usluge}\n\n[Potvrdite dolazak ili otkažite termin]({link_termin})\nTermin možete sami otkazati do {rok_otkazivanja}.\n\n{$footer}";
        EmailTemplate::query()->where('name', 'Termin rezerviran')->update(['body_markdown' => $oldBooked]);
        EmailTemplate::query()->where('name', 'Termin premješten')->update(['body_markdown' => 'Naš vlastiti tekst {link_termin}']);

        (require database_path('migrations/2026_12_11_120000_update_templates_confirm_attendance.php'))->up();

        expect($body('Termin rezerviran'))->toContain('{potvrda_dolaska}')
            ->and($body('Termin premješten'))->toBe('Naš vlastiti tekst {link_termin}');
    });

    it('keeps the line breaks of a typed text like "Što ponijeti" (user request 14.12.2026.)', function () {
        test()->location->update(['what_to_bring' => 'Uputnicu
   Popis lijekova

- nalaze <b>x</b>']);
        $renderer = app(TemplateRenderer::class);
        $mail = $renderer->render('x', 'Ponesite:

{sto_ponijeti}', $renderer->variablesFor(mailAppointment()));

        expect($mail->html)->toContain('Uputnicu<br />')
            ->toContain('Popis lijekova</p>')
            ->toContain('<p>- nalaze &lt;b&gt;x&lt;/b&gt;</p>')
            ->not->toContain('<pre>')
            ->and($mail->text)->toContain('Uputnicu
Popis lijekova');
    });

    it('keeps line breaks typed on Windows and in other texts, and leaves one-line values as they are', function () {
        test()->location->update(['arrival_instructions' => "Tramvaj 14\r\nStanica Siget", 'name' => 'Siget']);
        test()->service->update(['patient_instructions' => "Natašte.\r\n\r\nPonesite nalaze."]);
        $renderer = app(TemplateRenderer::class);
        $mail = $renderer->render('{datum}', "Lokacija: {lokacija}\n\n{upute_dolazak}\n\n{upute_usluge}", $renderer->variablesFor(mailAppointment()));

        expect($mail->html)->toContain('<p>Lokacija: Siget</p>')
            ->toContain('Tramvaj 14<br />')
            ->toContain('<p>Natašte.</p>')
            ->toContain('<p>Ponesite nalaze.</p>')
            ->and($mail->text)->toContain("Tramvaj 14\nStanica Siget")
            ->and($mail->subject)->not->toContain("\n");
    });

    it('keeps patient data out of the subject', function () {
        $r = app(TemplateRenderer::class)->render('{ime} {prezime}: termin {datum} u {vrijeme} – {ustanova}', 'x', [
            'ime' => 'Marko', 'prezime' => 'Horvat', 'datum' => '01.03.2027.', 'vrijeme' => '09:00', 'ustanova' => 'Savjetovalište',
        ]);

        expect($r->subject)->toBe(': termin 01.03.2027. u 09:00 – Savjetovalište');
    });
});

describe('TemplateResolver', function () {
    it('picks service + location, then service, then location, then global', function () {
        $resolver = app(TemplateResolver::class);
        $other = Location::factory()->create();
        EmailTemplate::query()->where('event', MailEvent::Booked->value)->delete();

        $global = EmailTemplate::factory()->create(['event' => MailEvent::Booked]);
        $byLocation = EmailTemplate::factory()->create(['event' => MailEvent::Booked, 'location_id' => $this->location->id]);
        $byService = EmailTemplate::factory()->create(['event' => MailEvent::Booked, 'service_id' => $this->service->id]);
        $both = EmailTemplate::factory()->create(['event' => MailEvent::Booked, 'service_id' => $this->service->id, 'location_id' => $this->location->id]);
        EmailTemplate::factory()->create(['event' => MailEvent::Booked, 'service_id' => $this->service->id, 'location_id' => $this->location->id, 'is_active' => false]);

        expect($resolver->resolve(MailEvent::Booked, $this->service->id, $this->location->id)->id)->toBe($both->id)
            ->and($resolver->resolve(MailEvent::Booked, $this->service->id, $other->id)->id)->toBe($byService->id)
            ->and($resolver->resolve(MailEvent::Booked, null, $this->location->id)->id)->toBe($byLocation->id)
            ->and($resolver->resolve(MailEvent::Booked, null, $other->id)->id)->toBe($global->id);

        $global->update(['is_active' => false]);
        expect($resolver->resolve(MailEvent::Booked, null, $other->id))->toBeNull();
    });

    it('seeds a default template for every event', function () {
        foreach (MailEvent::cases() as $event) {
            expect(EmailTemplate::query()->where('event', $event->value)->exists())->toBeTrue("Missing {$event->value}");
        }

        expect(app(TemplateResolver::class)->reminderOffsets())->toBe([2880]);
    });
});

describe('AppointmentMailer', function () {
    it('queues an encrypted mail and logs it without patient data in the subject', function () {
        $a = mailAppointment();

        $log = app(AppointmentMailer::class)->toPatient(MailEvent::Booked, $a);

        expect($log->status)->toBe(MailStatus::Queued)
            ->and($log->recipient_email)->toBe('marko@example.com')
            ->and($log->subject)->toBe('Termin 01.03.2027. u 09:00 – '.app(ClinicSettings::class)->name)
            ->and(DB::table('mail_logs')->value('recipient_email'))->not->toContain('marko'); // encrypted

        Mail::assertQueued(TemplateMail::class, fn (TemplateMail $m) => $m->hasTo('marko@example.com')
            && $m->mailLogId === $log->id
            && str_contains($m->htmlBody, 'Marko')
            && str_contains((string) $m->ics, 'BEGIN:VEVENT'));

        expect(new TemplateMail(1, 's', 'h', 't'))->toBeInstanceOf(ShouldBeEncrypted::class);
    });

    it('skips without an active template or address', function () {
        EmailTemplate::query()->where('event', MailEvent::Moved->value)->update(['is_active' => false]);
        $a = mailAppointment();

        expect(app(AppointmentMailer::class)->toPatient(MailEvent::Moved, $a)->status)->toBe(MailStatus::Skipped);

        $this->patient->update(['email' => null]);
        expect(app(AppointmentMailer::class)->toPatient(MailEvent::Booked, $a->fresh())->status)->toBe(MailStatus::Skipped);

        Mail::assertNothingQueued();
    });

    it('marks the log as sent or failed', function () {
        $log = app(AppointmentMailer::class)->toPatient(MailEvent::Booked, mailAppointment());

        $message = (new Email)->from('a@b.hr')->to('marko@example.com')->text('x');
        $message->getHeaders()->addTextHeader(TemplateMail::LOG_HEADER, (string) $log->id);
        event(new MessageSent(new SentMessage(new Symfony\Component\Mailer\SentMessage($message, Envelope::create($message)))));

        expect($log->fresh())->status->toBe(MailStatus::Sent)->sent_at->not->toBeNull();

        (new TemplateMail($log->id, 's', 'h', 't'))->failed(new RuntimeException('Connection to marko@example.com refused'));

        expect($log->fresh())->status->toBe(MailStatus::Failed)
            ->error->toBe('RuntimeException: Connection to [email] refused');
    });

    it('builds an .ics without the patient name', function () {
        $ics = app(IcsCalendar::class)->forAppointment(mailAppointment());

        expect($ics)->toContain('DTSTART:20270301T080000Z')
            ->toContain('DTEND:20270301T083000Z')
            ->toContain('SUMMARY:Prvi pregled')
            ->toContain('LOCATION:Centar\, Ilica 1')
            ->not->toContain('Horvat')
            ->not->toContain('Marko');
    });
});

describe('events → mails', function () {
    it('sends the verification link for an online booking, then booked + staff notice', function () {
        $created = app(BookOnline::class)($this->service, $this->location, CarbonImmutable::parse('2027-03-01 09:00', 'Europe/Zagreb'), [
            'first_name' => 'Marko', 'last_name' => 'Horvat', 'email' => 'novi@example.com', 'phone' => '091 111 222', 'date_of_birth' => '04.05.1980.',
        ]);

        Mail::assertQueued(TemplateMail::class, fn (TemplateMail $m) => $m->hasTo('novi@example.com')
            && str_contains($m->htmlBody, route('appointment.verification', $created->verificationToken)));

        app(VerifyAppointment::class)($created->appointment);

        expect(loggedEvents())->toBe([MailEvent::Verification, MailEvent::Booked, MailEvent::NewBookingStaff]);
        Mail::assertQueued(TemplateMail::class, fn (TemplateMail $m) => $m->hasTo('ana@ustanova.hr'));
        Mail::assertQueued(TemplateMail::class, fn (TemplateMail $m) => $m->hasTo('novi@example.com')
            && str_contains($m->htmlBody, $created->appointment->fresh()->manageUrl()));
    });

    it('rings the bell of the assigned staff member once the online booking is verified, without patient data', function () {
        $this->ana->update(['notify_new_booking' => false]); // the bell does not depend on the mail toggle
        $created = app(BookOnline::class)($this->service, $this->location, CarbonImmutable::parse('2027-03-01 09:00', 'Europe/Zagreb'), [
            'first_name' => 'Marko', 'last_name' => 'Horvat', 'email' => 'novi@example.com', 'phone' => '091 111 222', 'date_of_birth' => '04.05.1980.',
        ]);

        expect($this->ana->notifications()->count())->toBe(0);

        app(VerifyAppointment::class)($created->appointment);

        $notification = $this->ana->notifications()->sole();
        $data = json_encode($notification->data, JSON_UNESCAPED_UNICODE);

        expect($notification->data['title'])->toBe('Nova online rezervacija')
            ->and($data)->toContain('01.03.2027. 09:00')
            ->toContain(str_replace('/', '\/', '/admin/termini/'.$created->appointment->id))
            ->not->toContain('Marko')->not->toContain('Horvat')->not->toContain('novi@example.com')
            ->and(loggedEvents())->not->toContain(MailEvent::NewBookingStaff);
    });

    it('rings no bell for bookings made by staff', function () {
        app(CreateAppointment::class)(
            patient: $this->patient, service: $this->service, location: $this->location,
            start: CarbonImmutable::parse('2027-03-01 10:00', 'Europe/Zagreb'),
            source: AppointmentSource::Phone, user: $this->ana,
        );

        expect($this->ana->notifications()->count())->toBe(0);
    });

    it('sends nothing for a rolled-back online booking', function () {
        Appointment::factory()->at('2027-03-01 09:00', $this->service)->create(['user_id' => $this->ana->id, 'location_id' => $this->location->id]);

        expect(fn () => app(BookOnline::class)($this->service, $this->location, CarbonImmutable::parse('2027-03-01 09:00', 'Europe/Zagreb'), [
            'first_name' => 'X', 'last_name' => 'Y', 'email' => 'x@example.com', 'phone' => '091 111 222', 'date_of_birth' => '04.05.1980.',
        ]))->toThrow(SlotTakenException::class);

        expect(MailLog::count())->toBe(0);
        Mail::assertNothingQueued();
    });

    it('sends the confirmation for a staff booking only when asked', function () {
        mailAppointment();
        expect(MailLog::count())->toBe(0);

        app(CreateAppointment::class)(
            patient: $this->patient, service: $this->service, location: $this->location,
            start: CarbonImmutable::parse('2027-03-01 10:00', 'Europe/Zagreb'),
            source: AppointmentSource::Phone, user: $this->ana, notifyPatient: true,
        );

        expect(loggedEvents())->toBe([MailEvent::Booked]);
    });

    it('mails patient and staff when the patient cancels; the patient only when the clinic cancels with notice', function () {
        $a = mailAppointment();

        app(CancelAppointment::class)($a, Actor::Patient);
        expect(loggedEvents())->toBe([MailEvent::CancelledByPatient, MailEvent::CancelledByPatientStaff]);

        $b = mailAppointment(['starts_at' => CarbonImmutable::parse('2027-03-08 09:00', 'Europe/Zagreb')]);
        app(CancelAppointment::class)($b, Actor::Clinic, 'Bolest', notifyPatient: false);
        expect(MailLog::count())->toBe(2);

        $a->transitionTo(AppointmentStatus::Booked, Actor::Clinic);
        app(CancelAppointment::class)($a->fresh(), Actor::Clinic, 'Bolest', notifyPatient: true);
        expect(loggedEvents()[2])->toBe(MailEvent::CancelledByClinic);
        Mail::assertQueued(TemplateMail::class, fn (TemplateMail $m) => str_contains($m->htmlBody, 'Bolest'));
    });

    it('mails a moved appointment with notice', function () {
        $a = mailAppointment();

        app(MoveAppointment::class)($a, CarbonImmutable::parse('2027-03-01 10:00', 'Europe/Zagreb'));
        expect(MailLog::count())->toBe(0);

        app(MoveAppointment::class)($a->fresh(), CarbonImmutable::parse('2027-03-01 11:00', 'Europe/Zagreb'), notifyPatient: true);
        expect(loggedEvents())->toBe([MailEvent::Moved]);
        Mail::assertQueued(TemplateMail::class, fn (TemplateMail $m) => str_contains($m->htmlBody, '11:00') && $m->ics !== null);
    });

    it('respects the staff notification switches', function () {
        $this->ana->update(['notify_cancellation' => false]);

        app(CancelAppointment::class)(mailAppointment(), Actor::Patient);

        expect(loggedEvents())->toBe([MailEvent::CancelledByPatient]);
    });
});

describe('booking:send-reminders', function () {
    it('sends each reminder exactly once, inside its window', function () {
        // created 22.02., appointment 01.03. 09:00, reminder 48 h before = 27.02. 09:00
        $a = mailAppointment();

        $this->travelTo(CarbonImmutable::parse('2027-02-27 08:55', 'Europe/Zagreb'));
        $this->artisan('booking:send-reminders')->expectsOutput('Podsjetnika: 0');

        $this->travelTo(CarbonImmutable::parse('2027-02-27 09:00', 'Europe/Zagreb'));
        $this->artisan('booking:send-reminders')->expectsOutput('Podsjetnika: 1');
        $this->artisan('booking:send-reminders')->expectsOutput('Podsjetnika: 0');

        expect(loggedEvents())->toBe([MailEvent::Reminder])
            ->and(DB::table('sent_reminders')->where('appointment_id', $a->id)->count())->toBe(1);
    });

    it('sends every active reminder template', function () {
        EmailTemplate::query()->where('event', MailEvent::Reminder->value)->update(['is_active' => true]);
        mailAppointment();

        $this->travelTo(CarbonImmutable::parse('2027-02-28 10:00', 'Europe/Zagreb'));
        $this->artisan('booking:send-reminders')->expectsOutput('Podsjetnika: 2');
        expect(MailLog::query()->where('event', MailEvent::Reminder->value)->count())->toBe(2);
    });

    it('skips cancelled appointments and ones booked after the reminder time', function () {
        $cancelled = mailAppointment();
        $cancelled->transitionTo(AppointmentStatus::Cancelled);

        $this->travelTo(CarbonImmutable::parse('2027-02-28 12:00', 'Europe/Zagreb'));
        mailAppointment(['starts_at' => CarbonImmutable::parse('2027-03-01 10:00', 'Europe/Zagreb')]); // created inside the 48 h window

        $this->artisan('booking:send-reminders')->expectsOutput('Podsjetnika: 0');
        expect(MailLog::count())->toBe(0);
    });
});

describe('booking:daily-agenda', function () {
    it('mails each subscribed user once a day after the set time, only with appointments', function () {
        $this->ana->update(['notify_daily_agenda' => true]);
        User::factory()->create(['notify_daily_agenda' => true]); // no appointments
        app(BookingSettings::class)->fill(['daily_agenda_time' => '06:30'])->save();
        mailAppointment();

        $this->travelTo(CarbonImmutable::parse('2027-03-01 06:00', 'Europe/Zagreb'));
        $this->artisan('booking:daily-agenda')->assertSuccessful(); // too early
        expect(MailLog::count())->toBe(0);

        $this->travelTo(CarbonImmutable::parse('2027-03-01 06:35', 'Europe/Zagreb'));
        $this->artisan('booking:daily-agenda')->expectsOutput('Rasporeda: 1');
        $this->artisan('booking:daily-agenda')->expectsOutput('Rasporeda: 0');

        Mail::assertQueued(TemplateMail::class, fn (TemplateMail $m) => $m->hasTo('ana@ustanova.hr')
            && str_contains($m->htmlBody, '<table')
            && str_contains($m->htmlBody, 'Horvat M.')
            && $m->mailSubject === 'Raspored za 01.03.2027.');
    });
});

it('removes the address from the mail log when a patient is anonymized', function () {
    app(AppointmentMailer::class)->toPatient(MailEvent::Booked, mailAppointment());

    app(AnonymizePatient::class)($this->patient);

    expect(MailLog::sole())->recipient_email->toBeNull()->event->toBe(MailEvent::Booked);
});
