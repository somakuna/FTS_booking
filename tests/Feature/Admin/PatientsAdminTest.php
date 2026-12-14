<?php

use App\Actions\Patients\AnonymizePatient;
use App\Actions\Patients\MergePatients;
use App\Filament\Resources\Patients\Pages\CreatePatient;
use App\Filament\Resources\Patients\Pages\EditPatient;
use App\Filament\Resources\Patients\Pages\ListPatients;
use App\Filament\Resources\Patients\Pages\PatientDuplicates;
use App\Filament\Resources\Patients\Pages\ViewPatient;
use App\Filament\Resources\Patients\PatientResource;
use App\Filament\Resources\Patients\RelationManagers\AppointmentsRelationManager;
use App\Models\Appointment;
use App\Models\Comment;
use App\Models\Patient;
use App\Models\Tag;
use App\Models\User;
use App\Services\Patients\PatientExport;
use App\Services\Patients\PatientSearch;
use Filament\Forms\Components\TextInput;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->admin = User::factory()->create();
    $this->actingAs($this->admin);
    $this->marko = Patient::factory()->create([
        'first_name' => 'Marko', 'last_name' => 'Horvat', 'phone' => '091 234 5678',
        'email' => 'marko@example.com', 'date_of_birth' => '1980-05-04',
    ]);
});

it('opens the patient pages', function () {
    $this->get('/admin/pacijenti')->assertOk()->assertSee('Horvat Marko');
    $this->get('/admin/pacijenti/novi')->assertOk();
    $this->get('/admin/pacijenti/duplikati')->assertOk();
    $this->get("/admin/pacijenti/{$this->marko->id}")->assertOk()->assertSee('04.05.1980.');
    $this->get("/admin/pacijenti/{$this->marko->id}/uredi")->assertOk();
});

it('searches the table through PatientSearch', function () {
    $ivana = Patient::factory()->create(['first_name' => 'Ivana', 'last_name' => 'Babić']);

    Livewire::test(ListPatients::class)
        ->searchTable('babic')
        ->assertCanSeeTableRecords([$ivana])
        ->assertCanNotSeeTableRecords([$this->marko])
        ->searchTable('0912345678')
        ->assertCanSeeTableRecords([$this->marko])
        ->assertCanNotSeeTableRecords([$ivana]);
});

it('finds patients in the global search', function () {
    $results = PatientResource::getGlobalSearchResults('marko horvat');

    expect($results)->toHaveCount(1)
        ->and($results->first()->title)->toBe('Horvat Marko');
});

it('creates a patient with tags and shows possible duplicates while typing', function () {
    Livewire::test(CreatePatient::class)
        ->fillForm(['first_name' => 'Ivo', 'last_name' => 'Ivić', 'phone' => '+385 91 234 5678'])
        ->assertSee('Postoji sličan pacijent')
        ->assertSee('Horvat Marko')
        ->fillForm(['date_of_birth' => '1990-01-15', 'tags' => ['Polifarmacija']])
        ->call('create')
        ->assertHasNoFormErrors();

    $ivo = Patient::query()->latest('id')->first();

    expect($ivo->date_of_birth)->toBe('1990-01-15')
        ->and($ivo->tagsWithType(Tag::TYPE_PATIENT)->pluck('name')->all())->toBe(['Polifarmacija']);
});

it('rejects a date of birth in the future', function () {
    Livewire::test(CreatePatient::class)
        ->fillForm(['first_name' => 'Ivo', 'last_name' => 'Ivić', 'date_of_birth' => now()->addDay()->toDateString()])
        ->call('create')
        ->assertHasFormErrors(['date_of_birth']);
});

it('types the date of birth instead of picking it (user request 14.12.2026.)', function () {
    Livewire::test(CreatePatient::class)
        ->assertFormFieldExists('date_of_birth', fn ($field) => $field instanceof TextInput && $field->getMask() === '99.99.9999.')
        ->fillForm(['first_name' => 'Ivo', 'last_name' => 'Ivić', 'date_of_birth' => '4.5.1981'])
        ->assertSchemaStateSet(['date_of_birth' => '04.05.1981.'])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Patient::query()->latest('id')->first()->date_of_birth)->toBe('1981-05-04');

    Livewire::test(CreatePatient::class)
        ->fillForm(['first_name' => 'Ivo', 'last_name' => 'Ivić', 'date_of_birth' => '31.02.1981.'])
        ->call('create')
        ->assertHasFormErrors(['date_of_birth']);
});

it('reads a typed date of birth in the usual forms', function (string $typed, ?string $saved) {
    expect(Patient::parseDate($typed))->toBe($saved);
})->with([
    'mask output' => ['04.05.1980.', '1980-05-04'],
    'no last dot' => ['04.05.1980', '1980-05-04'],
    'short, with spaces' => ['4. 5. 1980.', '1980-05-04'],
    'stored form' => ['1980-05-04', '1980-05-04'],
    'leap day' => ['29.02.2024.', '2024-02-29'],
    'no leap day' => ['29.02.2023.', null],
    'month 13' => ['01.13.1980.', null],
    'half typed' => ['04.05.19', null],
    'text' => ['abc', null],
]);

it('saves a patient without a date of birth and checks its range (user request 14.12.2026.)', function () {
    Livewire::test(CreatePatient::class)
        ->fillForm(['first_name' => 'Ivo', 'last_name' => 'Ivić', 'date_of_birth' => ''])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Patient::query()->latest('id')->first()->date_of_birth)->toBeNull();

    Livewire::test(CreatePatient::class)
        ->fillForm(['first_name' => 'Ana', 'last_name' => 'Anić', 'date_of_birth' => '04.05.19'])
        ->call('create')
        ->assertHasFormErrors(['date_of_birth'])
        ->assertSee('Upiši datum kao dd.mm.gggg., npr. 04.05.1980.');

    Livewire::test(CreatePatient::class)
        ->fillForm(['first_name' => 'Ana', 'last_name' => 'Anić', 'date_of_birth' => '31.12.1899.'])
        ->call('create')
        ->assertHasFormErrors(['date_of_birth'])
        ->assertSee('Datum rođenja mora biti između 01.01.1900. i danas.');

    Livewire::test(CreatePatient::class)
        ->fillForm(['first_name' => 'Ana', 'last_name' => 'Anić', 'date_of_birth' => '01.01.1900.'])
        ->call('create')
        ->assertHasNoFormErrors();
});

it('edits a patient, the date of birth shown as dd.mm.yyyy.', function () {
    Livewire::test(EditPatient::class, ['record' => $this->marko->id])
        ->assertSchemaStateSet(['date_of_birth' => '04.05.1980.'])
        ->fillForm(['phone' => '098 765 432'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($this->marko->fresh()->phone)->toBe('098 765 432')
        ->and($this->marko->fresh()->date_of_birth)->toBe('1980-05-04');
});

describe('merge', function () {
    beforeEach(function () {
        $this->duplicate = Patient::factory()->create([
            'first_name' => 'Marko', 'last_name' => 'Horvat', 'phone' => '0912345678',
            'email' => 'novi@example.com', 'date_of_birth' => null,
        ]);
    });

    it('moves appointments, comments and tags to the main record', function () {
        $appointment = Appointment::factory()->create(['patient_id' => $this->duplicate->id]);
        $comment = Comment::factory()->create(['commentable_id' => $this->duplicate->id]);
        $this->duplicate->attachTag('Alergija', Tag::TYPE_PATIENT);

        app(MergePatients::class)($this->marko, $this->duplicate, ['email' => 'duplicate'], $this->admin);

        $marko = $this->marko->fresh();

        expect($appointment->fresh()->patient_id)->toBe($marko->id)
            ->and($comment->fresh()->commentable_id)->toBe($marko->id)
            ->and($marko->tagsWithType(Tag::TYPE_PATIENT)->pluck('name')->all())->toBe(['Alergija'])
            ->and($marko->email)->toBe('novi@example.com')       // chosen
            ->and($marko->date_of_birth)->toBe('1980-05-04')     // kept, duplicate had none
            ->and(Patient::withTrashed()->find($this->duplicate->id))
            ->merged_into_id->toBe($marko->id)
            ->deleted_at->not->toBeNull()
            ->and(app(PatientSearch::class)->search('novi@example.com')->pluck('id')->all())->toBe([$marko->id]);

        $log = Activity::query()->where('event', 'merged')->sole();
        expect($log->properties->all())->toBe(['merged_patient_id' => $this->duplicate->id])
            ->and(json_encode($log->toArray()))->not->toContain('Horvat');
    });

    it('is offered on the duplicates page and merges from the patient page', function () {
        Livewire::test(PatientDuplicates::class)
            ->assertSee('isti telefon')
            ->assertSee('Horvat Marko');

        Livewire::test(ViewPatient::class, ['record' => $this->marko->id])
            ->callAction('merge', data: ['duplicate_id' => $this->duplicate->id, 'choices' => ['email' => 'primary']])
            ->assertHasNoFormErrors();

        expect(Patient::query()->find($this->duplicate->id))->toBeNull()
            ->and($this->marko->fresh()->email)->toBe('marko@example.com');

        Livewire::test(PatientDuplicates::class)->assertSee('Nema mogućih duplikata');
    });

    it('hides a pair marked as not a duplicate', function () {
        Livewire::test(PatientDuplicates::class)
            ->callTableAction('notDuplicate', "{$this->marko->id}-{$this->duplicate->id}");

        expect(DB::table('patient_not_duplicates')->count())->toBe(1);

        Livewire::test(PatientDuplicates::class)->assertSee('Nema mogućih duplikata');
    });
});

describe('GDPR', function () {
    it('exports the patient with appointments and answers, without comments', function () {
        Appointment::factory()->at('2027-03-01 09:00')->create([
            'patient_id' => $this->marko->id,
            'custom_fields' => ['1' => ['label' => 'Lijekovi', 'value' => 'Aspirin']],
        ]);
        Comment::factory()->create(['commentable_id' => $this->marko->id, 'body' => 'Interna bilješka']);

        $data = app(PatientExport::class)->toArray($this->marko);
        $json = json_encode($data, JSON_UNESCAPED_UNICODE);

        expect($data['pacijent']['prezime'])->toBe('Horvat')
            ->and($data['termini'][0]['pocetak'])->toBe('2027-03-01 09:00')
            ->and($data['termini'][0]['odgovori'])->toBe([['pitanje' => 'Lijekovi', 'odgovor' => 'Aspirin']])
            ->and($json)->not->toContain('Interna bilješka');

        Livewire::test(ViewPatient::class, ['record' => $this->marko->id])
            ->callAction('gdprExport')
            ->assertFileDownloaded("pacijent-{$this->marko->id}.json");

        expect(Activity::query()->where('event', 'gdpr_export')->count())->toBe(1);
    });

    it('anonymizes: PII, blind indexes, answers and comments are gone, appointments stay', function () {
        $appointment = Appointment::factory()->create([
            'patient_id' => $this->marko->id,
            'custom_fields' => ['1' => ['label' => 'Lijekovi', 'value' => 'Aspirin']],
        ]);
        Comment::factory()->create(['commentable_id' => $this->marko->id]);
        Comment::factory()->create(['commentable_type' => (new Appointment)->getMorphClass(), 'commentable_id' => $appointment->id]);
        $this->marko->attachTag('Alergija', Tag::TYPE_PATIENT);

        Livewire::test(ViewPatient::class, ['record' => $this->marko->id])
            ->callAction('anonymize', data: ['confirm' => 'krivo'])
            ->assertHasFormErrors(['confirm']);

        expect($this->marko->fresh()->isAnonymized())->toBeFalse();

        Livewire::test(ViewPatient::class, ['record' => $this->marko->id])
            ->callAction('anonymize', data: ['confirm' => 'ANONIMIZIRAJ'])
            ->assertHasNoFormErrors();

        $marko = $this->marko->fresh();

        expect($marko->isAnonymized())->toBeTrue()
            ->and($marko->only(Patient::PII))->each->toBeNull()
            ->and($marko->full_name)->toBe("Anonimizirani pacijent #{$marko->id}")
            ->and(DB::table('blind_indexes')->where('indexable_id', $marko->id)->where('indexable_type', $marko->getMorphClass())->count())->toBe(0)
            ->and($appointment->fresh())->not->toBeNull()
            ->and($appointment->fresh()->custom_fields)->toBeNull()
            ->and(Comment::withTrashed()->count())->toBe(0)
            ->and($marko->tags)->toBeEmpty()
            ->and(app(PatientSearch::class)->search('horvat'))->toBeEmpty();

        Livewire::test(ViewPatient::class, ['record' => $marko->id])
            ->assertActionHidden('anonymize')
            ->assertActionHidden('edit')
            ->assertActionHidden('merge');
    });

    it('anonymizes only once', function () {
        $action = app(AnonymizePatient::class);
        $action($this->marko);
        $first = $this->marko->fresh()->anonymized_at;

        $this->travel(1)->day();
        $action($this->marko->fresh());

        expect($this->marko->fresh()->anonymized_at->eq($first))->toBeTrue();
    });
});

it('shows the patient appointments in tabs', function () {
    $this->travelTo('2027-02-22 08:00');
    $upcoming = Appointment::factory()->at('2027-03-01 09:00')->create(['patient_id' => $this->marko->id]);
    $past = Appointment::factory()->at('2027-02-01 09:00')->create(['patient_id' => $this->marko->id]);

    Livewire::test(AppointmentsRelationManager::class, [
        'ownerRecord' => $this->marko,
        'pageClass' => ViewPatient::class,
    ])
        ->assertCanSeeTableRecords([$upcoming])
        ->assertCanNotSeeTableRecords([$past])
        ->set('activeTab', 'past')
        ->assertCanSeeTableRecords([$past])
        ->assertCanNotSeeTableRecords([$upcoming]);
});

describe('different contact from an online booking (user request 05.12.2026.)', function () {
    beforeEach(function () {
        $this->marko->notePendingContact('marko.novi@example.com', '091 234 5678');
        $this->marko->refresh();
    });

    it('shows it on the patient and offers "Provjeri kontakt"', function () {
        expect($this->marko->pending_email)->toBe('marko.novi@example.com')
            ->and($this->marko->pending_phone)->toBeNull() // same number: nothing pending
            ->and($this->marko->tagsWithType(Tag::TYPE_PATIENT)->pluck('name')->all())->toBe([Patient::CHECK_CONTACT_TAG]);

        Livewire::test(ViewPatient::class, ['record' => $this->marko->id])
            ->assertSee('Drugačiji kontakt iz online rezervacije')
            ->assertSee('marko.novi@example.com')
            ->assertActionVisible('checkContact');
    });

    it('takes over the ticked contact and removes the tag', function () {
        Livewire::test(ViewPatient::class, ['record' => $this->marko->id])
            ->callAction('checkContact', data: ['take_email' => true])
            ->assertHasNoActionErrors()
            ->assertNotified('Kontakt je ažuriran.')
            ->assertActionHidden('checkContact');

        $marko = $this->marko->fresh();
        expect($marko->email)->toBe('marko.novi@example.com')
            ->and($marko->hasPendingContact())->toBeFalse()
            ->and($marko->tagsWithType(Tag::TYPE_PATIENT))->toBeEmpty();
    });

    it('keeps the stored contact when nothing is ticked (a typo)', function () {
        Livewire::test(ViewPatient::class, ['record' => $this->marko->id])
            ->callAction('checkContact', data: ['take_email' => false])
            ->assertNotified('Zadržan je postojeći kontakt.');

        $marko = $this->marko->fresh();
        expect($marko->email)->toBe('marko@example.com')
            ->and($marko->hasPendingContact())->toBeFalse()
            ->and($marko->tagsWithType(Tag::TYPE_PATIENT))->toBeEmpty();
    });

    it('is settled when staff edit the contact by hand, not by other edits', function () {
        Livewire::test(EditPatient::class, ['record' => $this->marko->id])
            ->fillForm(['first_name' => 'Marko Ivan'])
            ->call('save')
            ->assertHasNoFormErrors();
        expect($this->marko->fresh()->hasPendingContact())->toBeTrue();

        Livewire::test(EditPatient::class, ['record' => $this->marko->id])
            ->fillForm(['email' => 'treci@example.com'])
            ->call('save')
            ->assertHasNoFormErrors();
        $marko = $this->marko->fresh();
        expect($marko->hasPendingContact())->toBeFalse()
            ->and($marko->tagsWithType(Tag::TYPE_PATIENT))->toBeEmpty();
    });

    it('is shown on the appointment as a patient tag', function () {
        $appointment = Appointment::factory()->for($this->marko)->create();

        $this->get("/admin/termini/{$appointment->id}")->assertOk()->assertSee('Tagovi pacijenta')->assertSee(Patient::CHECK_CONTACT_TAG);
    });

    it('moves with the duplicate on merge, and the tag never stays without it', function () {
        // Marko (with the contact waiting) is merged into a new primary record.
        $primary = Patient::factory()->create(['email' => 'marko@example.com', 'phone' => '091 234 5678', 'date_of_birth' => '1980-05-04']);
        app(MergePatients::class)($primary, $this->marko);

        $primary->refresh();
        expect($primary->pending_email)->toBe('marko.novi@example.com')
            ->and($primary->tagsWithType(Tag::TYPE_PATIENT)->pluck('name')->all())->toBe([Patient::CHECK_CONTACT_TAG]);

        // A stale tag without a waiting contact is dropped on merge.
        $other = Patient::factory()->create();
        $other->attachTag(Patient::CHECK_CONTACT_TAG, Tag::TYPE_PATIENT);
        $clean = Patient::factory()->create();
        app(MergePatients::class)($clean, $other);

        expect($clean->fresh()->tagsWithType(Tag::TYPE_PATIENT))->toBeEmpty();
    });

    it('is encrypted, erased by anonymization and included in the GDPR export', function () {
        expect((string) DB::table('patients')->where('id', $this->marko->id)->value('pending_email'))
            ->not->toBe('')->not->toContain('marko.novi');

        expect(app(PatientExport::class)->toArray($this->marko)['pacijent']['novi_kontakt_neprovjeren'])
            ->toBe(['email' => 'marko.novi@example.com', 'telefon' => null]);

        app(AnonymizePatient::class)($this->marko);

        $raw = DB::table('patients')->where('id', $this->marko->id)->first();
        expect($raw->pending_email)->toBeNull()->and($raw->pending_phone)->toBeNull();
    });
});
