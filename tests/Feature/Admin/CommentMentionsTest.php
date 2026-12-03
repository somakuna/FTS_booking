<?php

use App\Actions\Comments\NotifyMentions;
use App\Filament\RelationManagers\CommentsRelationManager;
use App\Filament\Resources\Appointments\Pages\ViewAppointment;
use App\Models\Appointment;
use App\Models\Comment;
use App\Models\Patient;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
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

it('notifies tagged staff from the comment form, without patient data', function () {
    Livewire::test(CommentsRelationManager::class, ['ownerRecord' => $this->appointment, 'pageClass' => ViewAppointment::class])
        ->callAction(TestAction::make('create')->table(), data: [
            'body' => 'Nazvati pacijenta zbog nalaza.',
            'mentions' => [$this->ana->id],
        ])
        ->assertHasNoErrors();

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
