<?php

use App\Actions\Comments\NotifyMentions;
use App\Filament\RelationManagers\CommentsRelationManager;
use App\Filament\Resources\Appointments\AppointmentResource;
use App\Filament\Resources\Appointments\Pages\ViewAppointment;
use App\Filament\Resources\Patients\Pages\ViewPatient;
use App\Filament\Resources\Patients\PatientResource;
use App\Models\Appointment;
use App\Models\Comment;
use App\Models\Patient;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Livewire\DatabaseNotifications;
use Filament\Notifications\Notification;
use Illuminate\Notifications\DatabaseNotification;
use Livewire\Livewire;

beforeEach(function () {
    $this->author = User::factory()->create(['name' => 'Ivo']);
    $this->ana = User::factory()->create(['name' => 'Ana']);
    $this->marta = User::factory()->create(['name' => 'Marta']);
    $this->actingAs($this->author);

    $this->appointment = Appointment::factory()
        ->for(Patient::factory()->create(['first_name' => 'Tajno', 'last_name' => 'Ime']))
        ->at('2027-03-01 09:00')
        ->create();
});

function chat(Appointment $appointment)
{
    return Livewire::test(CommentsRelationManager::class, ['ownerRecord' => $appointment, 'pageClass' => ViewAppointment::class]);
}

it('shows comments as a chat, oldest first, with author, 24h time and tagged staff', function () {
    $this->travelTo('2027-02-20 14:05');
    $first = $this->appointment->comments()->create(['body' => 'Prva poruka']);
    $first->mentions()->attach($this->ana->id);
    $this->travelTo('2027-02-20 16:30');
    $this->actingAs($this->ana);
    $this->appointment->comments()->create(['body' => 'Druga poruka']);

    chat($this->appointment)
        ->assertSeeInOrder(['Ivo', '20.02.2027. 15:05', 'Prva poruka', '@Ana', 'Ana', '20.02.2027. 17:30', 'Druga poruka'])
        ->assertDontSeeHtml('<table');
});

it('requires text and sends with the composer', function () {
    chat($this->appointment)->call('send')->assertHasErrors(['composer.body' => 'required']);

    expect(Comment::count())->toBe(0);
});

it('lets only the author edit or delete, re-notifying newly tagged staff', function () {
    $mine = $this->appointment->comments()->create(['body' => 'Moj']);
    $this->actingAs($this->ana);
    $theirs = $this->appointment->comments()->create(['body' => 'Anin']);
    $this->actingAs($this->author);

    chat($this->appointment)
        ->assertActionVisible(TestAction::make('editComment')->arguments(['comment' => $mine->id]))
        ->callAction(TestAction::make('editComment')->arguments(['comment' => $mine->id]), data: ['body' => 'Moj ispravljeni', 'mentions' => [$this->marta->id]])
        ->assertHasNoErrors()
        ->callAction(TestAction::make('deleteComment')->arguments(['comment' => $theirs->id]))
        ->assertStatus(403);

    expect($mine->fresh()->body)->toBe('Moj ispravljeni')
        ->and($theirs->fresh())->not->toBeNull()
        ->and(DatabaseNotification::query()->where('notifiable_id', $this->marta->id)->count())->toBe(1);

    chat($this->appointment)->callAction(TestAction::make('deleteComment')->arguments(['comment' => $mine->id]));

    expect(Comment::query()->find($mine->id))->toBeNull();
});

it('opens the edit and delete windows in the browser, not only on the server', function () {
    $mine = $this->appointment->comments()->create(['body' => 'Moj komentar']);
    // The browser puts the modal (the "action-modals" partial) into a
    // placeholder on the page; a relation manager without a table must
    // render that placeholder itself, or clicks open nothing.
    expect(chat($this->appointment)->html())->toContain('wire:partial="action-modals"');

    $modal = fn (string $action) => chat($this->appointment)
        ->mountAction(TestAction::make($action)->arguments(['comment' => $mine->id]))
        ->effects['partials']['action-modals'] ?? '';

    expect($modal('editComment'))->toContain('Uredi komentar')
        ->and($modal('deleteComment'))->toContain('Obrisati komentar?');
});

it('notifies tagged staff from the comment form, without patient data', function () {
    chat($this->appointment)
        ->set('composer.body', 'Nazvati pacijenta zbog nalaza.')
        ->set('composer.mentions', [$this->ana->id])
        ->call('send')
        ->assertHasNoErrors()
        ->assertSet('composer.body', null);

    $comment = Comment::sole();
    $notification = DatabaseNotification::query()->sole();
    $data = json_encode($notification->data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    expect($comment->mentions->pluck('id')->all())->toBe([$this->ana->id])
        ->and($notification->notifiable_id)->toBe($this->ana->id)
        ->and($data)->toContain('Spomenuti ste u komentaru')
        ->and($data)->toContain('Ivo · termin 01.03.2027. 09:00')
        ->and($data)->toContain('/admin/termini/'.$this->appointment->id)
        ->and($data)->not->toContain('Tajno')
        ->and($data)->not->toContain('nalaza');
});

it('notifies only newly tagged users on edit, never the author', function () {
    $comment = $this->appointment->comments()->create(['body' => 'Prvi']);
    $notify = app(NotifyMentions::class);

    expect($notify($comment, [$this->ana->id, $this->author->id]))->toBe([$this->ana->id])
        ->and($notify($comment, [$this->ana->id, $this->marta->id]))->toBe([$this->marta->id])
        ->and($comment->mentions()->pluck('users.id')->sort()->values()->all())->toBe([$this->ana->id, $this->marta->id])
        ->and(DatabaseNotification::query()->count())->toBe(2)
        ->and(DatabaseNotification::query()->where('notifiable_id', $this->author->id)->exists())->toBeFalse();
});

it('links a patient comment to the patient page', function () {
    $patient = $this->appointment->patient;
    $comment = $patient->comments()->create(['body' => 'Napomena']);

    app(NotifyMentions::class)($comment, [$this->ana->id]);

    expect(json_encode(DatabaseNotification::query()->sole()->data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES))->toContain('/admin/pacijenti/'.$patient->id)
        ->and(json_encode(DatabaseNotification::query()->sole()->data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES))->toContain('pacijent #'.$patient->id);
});

it('does not notify inactive staff', function () {
    $this->marta->update(['is_active' => false]);
    $comment = $this->appointment->comments()->create(['body' => 'X']);

    expect(app(NotifyMentions::class)($comment, [$this->marta->id]))->toBe([]);
});

it('shows the bell in the admin', function () {
    $this->get('/admin')->assertOk()->assertSee('fi-topbar-database-notifications-btn', false);
});

it('shows comments always open on the appointment and patient pages, not in a tab (user request 05.12.2026.)', function () {
    $this->appointment->comments()->create(['body' => 'Nazvati prije dolaska']);

    foreach ([
        ViewAppointment::class => $this->appointment,
        ViewPatient::class => $this->appointment->patient,
    ] as $page => $record) {
        Livewire::test($page, ['record' => $record->getKey()])
            ->assertSeeLivewire(CommentsRelationManager::class)
            ->assertSee('Komentari');
    }

    // Not a relation manager tab any more (it is embedded by the page itself).
    expect(AppointmentResource::getRelations())->not->toContain(CommentsRelationManager::class)
        ->and(PatientResource::getRelations())->not->toContain(CommentsRelationManager::class);

    $this->get(AppointmentResource::getUrl('view', ['record' => $this->appointment]))->assertOk();
    $this->get(PatientResource::getUrl('view', ['record' => $this->appointment->patient]))->assertOk();
});

it('lays out the composer: comment full width, then staff to notify and Send in one row (user request 05.12.2026.)', function () {
    $html = chat($this->appointment)->html();

    expect($html)->toMatch('/<form[^>]*id="comment-composer"[\s\S]*Novi komentar[\s\S]*Obavijesti osoblje[\s\S]*type="submit"[\s\S]*Pošalji[\s\S]*<\/form>/');
});

it('shows unread notifications in bold, read ones plain (user request 14.12.2026.)', function () {
    $this->actingAs($this->ana);
    $notify = fn (string $title) => Notification::make()->title($title)->sendToDatabase($this->ana);
    $notify('Stara obavijest');
    DatabaseNotification::query()->update(['read_at' => now()]);
    $notify('Nova obavijest');

    $html = Livewire::test(DatabaseNotifications::class)->set('isOpen', true)->html();

    expect($html)->toMatch('/fi-no-notification-unread-ctn(?:(?!fi-no-notification-read-ctn).)*Nova obavijest/s')
        ->toMatch('/fi-no-notification-read-ctn(?:(?!fi-no-notification-unread-ctn).)*Stara obavijest/s')
        ->and(file_get_contents(resource_path('css/filament/admin/theme.css')))
        ->toContain('.fi-no-notification-unread-ctn .fi-no-notification-title { font-weight: 700; }');
});
