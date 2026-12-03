<?php

use App\Enums\MailEvent;
use App\Enums\MailStatus;
use App\Filament\Resources\Appointments\Pages\ViewAppointment;
use App\Filament\Resources\EmailTemplates\Pages\CreateEmailTemplate;
use App\Filament\Resources\EmailTemplates\Pages\EditEmailTemplate;
use App\Filament\Resources\MailLogs\Pages\ListMailLogs;
use App\Mail\TemplateMail;
use App\Models\Appointment;
use App\Models\EmailTemplate;
use App\Models\MailLog;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

beforeEach(function () {
    Mail::fake();
    $this->admin = User::factory()->create(['email' => 'admin@ustanova.hr']);
    $this->actingAs($this->admin);
});

it('opens the template and mail log pages', function () {
    $template = EmailTemplate::query()->where('event', MailEvent::Booked->value)->first();
    Appointment::factory()->create();

    $this->get('/admin/predlosci-mailova')->assertOk()->assertSee('Termin rezerviran');
    $this->get('/admin/predlosci-mailova/create')->assertOk();
    $this->get("/admin/predlosci-mailova/{$template->id}/edit")->assertOk()->assertSee('Pregled');
    $this->get('/admin/mail-log')->assertOk();
});

it('previews the template and warns about unknown variables', function () {
    $template = EmailTemplate::query()->where('event', MailEvent::Booked->value)->first();

    Livewire::test(EditEmailTemplate::class, ['record' => $template->id])
        ->fillForm(['body_markdown' => 'Bok {ime}, {krivo}'])
        ->assertSee('Nepoznate varijable')
        ->assertSee('{krivo}');
});

it('creates a reminder with the offset in hours', function () {
    Livewire::test(CreateEmailTemplate::class)
        ->fillForm([
            'name' => 'Podsjetnik 3 h',
            'event' => MailEvent::Reminder->value,
            'offset_minutes' => 3,
            'subject' => 'Danas u {vrijeme}',
            'body_markdown' => 'Bok {ime}',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(EmailTemplate::query()->where('name', 'Podsjetnik 3 h')->sole())
        ->offset_minutes->toBe(180)
        ->recipient->value->toBe('patient');
});

it('requires an offset for reminders', function () {
    Livewire::test(CreateEmailTemplate::class)
        ->fillForm(['name' => 'X', 'event' => MailEvent::Reminder->value, 'subject' => 'x', 'body_markdown' => 'x'])
        ->call('create')
        ->assertHasFormErrors(['offset_minutes' => 'required']);
});

it('sends a test mail to the signed-in user', function () {
    $template = EmailTemplate::query()->where('event', MailEvent::Booked->value)->first();

    Livewire::test(EditEmailTemplate::class, ['record' => $template->id])->callAction('sendTest');

    Mail::assertQueued(TemplateMail::class, fn (TemplateMail $m) => $m->hasTo('admin@ustanova.hr'));
    expect(MailLog::sole())->user_id->toBe($this->admin->id)->status->toBe(MailStatus::Queued);
});

it('sends a manual mail from the appointment and shows it in the log', function () {
    $appointment = Appointment::factory()->create(['patient_id' => Patient::factory()->create(['email' => 'p@example.com'])->id]);
    $template = EmailTemplate::query()->where('event', MailEvent::Manual->value)->first();

    Livewire::test(ViewAppointment::class, ['record' => $appointment->id])
        ->callAction('sendMail', data: ['template_id' => $template->id])
        ->assertHasNoFormErrors();

    Mail::assertQueued(TemplateMail::class, fn (TemplateMail $m) => $m->hasTo('p@example.com'));

    Livewire::test(ListMailLogs::class)
        ->assertCanSeeTableRecords(MailLog::all())
        ->assertSee('p@example.com');
});

it('hides the manual mail when the patient has no email', function () {
    $appointment = Appointment::factory()->create(['patient_id' => Patient::factory()->create(['email' => null])->id]);

    Livewire::test(ViewAppointment::class, ['record' => $appointment->id])->assertActionHidden('sendMail');
});
