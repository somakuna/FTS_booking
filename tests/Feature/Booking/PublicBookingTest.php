<?php

use App\Actions\Appointments\BookOnline;
use App\Enums\AppointmentSource;
use App\Enums\AppointmentStatus;
use App\Enums\FieldType;
use App\Events\AppointmentCreated;
use App\Events\AppointmentStatusChanged;
use App\Livewire\Booking\BookingWizard;
use App\Models\Appointment;
use App\Models\BookingField;
use App\Models\Comment;
use App\Models\Location;
use App\Models\Patient;
use App\Models\Service;
use App\Models\Tag;
use App\Models\User;
use App\Models\WorkSchedule;
use App\Settings\BookingSettings;
use App\Support\Token;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use RyanChandler\LaravelCloudflareTurnstile\Facades\Turnstile;

beforeEach(function () {
    // Monday 22.02.2027. 08:00; rules: 24 h notice, 60 days ahead
    $this->travelTo(CarbonImmutable::parse('2027-02-22 08:00', 'Europe/Zagreb'));
    config(['services.turnstile.key' => 'site-key', 'services.turnstile.secret' => 'secret']);
    Turnstile::fake();

    $this->location = Location::factory()->create(['name' => 'Centar', 'phone' => '01 234 5678']);
    $this->service = Service::factory()->create(['name' => 'Prvi pregled', 'duration_minutes' => 30]);
    $this->ana = User::factory()->create();
    $this->service->locations()->attach($this->location);
    $this->service->users()->attach($this->ana);
    // Mondays 08:00–10:00
    WorkSchedule::factory()->create(['user_id' => $this->ana->id, 'location_id' => $this->location->id, 'starts_at' => '08:00', 'ends_at' => '10:00']);
});

function person(array $overrides = []): array
{
    return [
        'first_name' => 'Marko',
        'last_name' => 'Horvat',
        'email' => 'marko@example.com',
        'phone' => '091 234 5678',
        'date_of_birth' => '1980-05-04', // what the browser's date input sends
        ...$overrides,
    ];
}

/** Verifies by POST and returns the manage token from the redirect. */
function verifyLink(string $verificationToken): string
{
    $location = test()->post('/potvrda/'.$verificationToken)->headers->get('Location');

    return basename($location);
}

/** Wizard at step 5 for Monday 01.03.2027. 09:00. */
function wizardAtDetails()
{
    return Livewire::test(BookingWizard::class)
        ->call('chooseLocation', test()->location->id)
        ->call('chooseService', test()->service->id)
        ->call('nextMonth')
        ->call('chooseDate', '2027-03-01')
        ->call('chooseTime', '09:00')
        ->assertSet('step', 5);
}

describe('wizard', function () {
    it('shows the booking page', function () {
        $this->get('/')->assertOk()->assertSee('Gdje želite doći?')->assertSee('Centar');
    });

    it('offers only days and times with free slots', function () {
        $wizard = Livewire::test(BookingWizard::class)
            ->call('chooseLocation', $this->location->id)
            ->call('chooseService', $this->service->id)
            ->assertSet('step', 3);

        // February: today is too close (24 h notice); next Monday is free
        expect($wizard->instance()->availableDays)->toBe([]);

        $wizard->call('nextMonth');
        expect($wizard->instance()->availableDays)->toContain('2027-03-01', '2027-03-08')
            ->not->toContain('2027-03-02');

        $wizard->call('chooseDate', '2027-03-01')
            ->assertSet('step', 4)
            ->assertSee('09:30');

        expect($wizard->instance()->times)->toBe(['08:00', '08:15', '08:30', '08:45', '09:00', '09:15', '09:30']);
    });

    it('rejects a day without slots', function () {
        Livewire::test(BookingWizard::class)
            ->call('chooseLocation', $this->location->id)
            ->call('chooseService', $this->service->id)
            ->call('chooseDate', '2027-03-02')
            ->assertStatus(404);
    });

    it('accepts a day of another month than the one shown (fast clicks while switching months)', function () {
        Livewire::test(BookingWizard::class)
            ->call('chooseLocation', test()->location->id)
            ->call('chooseService', test()->service->id)
            ->call('nextMonth')
            ->call('nextMonth')
            ->call('chooseDate', '2027-03-01')
            ->assertSet('step', 4)
            ->assertSet('month', '2027-03');
    });

    it('rejects a malformed or unavailable date', function () {
        $wizard = Livewire::test(BookingWizard::class)
            ->call('chooseLocation', test()->location->id)
            ->call('chooseService', test()->service->id);

        $wizard->call('chooseDate', 'x')->assertStatus(404);
        $wizard->call('chooseDate', '2030-01-07')->assertStatus(404);
    });

    it('shows the choices in the breadcrumb and goes back to a clicked step', function () {
        wizardAtDetails()
            ->assertSeeInOrder([$this->location->name, $this->service->name, '01.03.2027.', '09:00'])
            // Phone version (user request 03.12.2026.): step counter, progress bar, rows of choices
            ->assertSee('Korak 5 od 5')
            ->assertSeeHtml('class="space-y-3 sm:hidden"')
            ->assertSeeHtml('wire:click="goToStep(3)"')
            ->call('goToStep', 3)
            ->assertSet('step', 3)
            ->assertSet('date', '2027-03-01')
            ->call('goToStep', 5)
            ->assertSet('step', 3)
            ->call('goToStep', 1)
            ->assertSet('step', 1)
            ->assertSet('locationId', $this->location->id);
    });

    it('books: new patient, pending appointment, event with tokens', function () {
        Event::fake([AppointmentCreated::class]);

        wizardAtDetails()
            ->set('person', person())
            ->set('consent', true)
            ->set('turnstile', Turnstile::dummy())
            ->call('submit')
            ->assertHasNoErrors()
            ->assertSet('step', 6)
            ->assertSee('Provjerite email');

        $a = Appointment::sole();
        $patient = Patient::sole();

        expect($a->status)->toBe(AppointmentStatus::PendingVerification)
            ->and($a->source)->toBe(AppointmentSource::Online)
            ->and($a->starts_at->setTimezone('Europe/Zagreb')->format('Y-m-d H:i'))->toBe('2027-03-01 09:00')
            ->and($a->patient_id)->toBe($patient->id)
            ->and($patient->full_name)->toBe('Horvat Marko')
            ->and($patient->date_of_birth)->toBe('1980-05-04')
            ->and($patient->privacy_consent_at)->not->toBeNull();

        Event::assertDispatched(AppointmentCreated::class, fn ($e) => $e->verificationToken !== null && ! $e->notifyPatient);
    });

    it('books without needless queries (user request 04.12.2026.)', function () {
        $wizard = wizardAtDetails()
            ->set('person', person())
            ->set('consent', true)
            ->set('turnstile', Turnstile::dummy());

        DB::flushQueryLog();
        DB::enableQueryLog();
        $wizard->call('submit')->assertSet('step', 6);
        $queries = array_column(DB::getQueryLog(), 'query');
        DB::disableQueryLog();

        // No column lookup ($guarded), no re-read after insert, no reload
        // of relations already in memory for the mails.
        expect(implode("\n", $queries))->not->toContain('pragma_table_xinfo')
            ->and(array_filter($queries, fn ($q) => preg_match('/^select \* from "(patients|appointments)" where "id" = \?/', $q)))->toBeEmpty()
            ->and(array_filter($queries, fn ($q) => preg_match('/from "(patients|services|locations|users)" where "\w+"\."id" in/', $q)))->toBeEmpty()
            ->and(count($queries))->toBeLessThanOrEqual(35);
    });

    it('keeps every appointments column fillable', function () {
        // $fillable replaced $guarded (no column lookup): a new column that
        // is not added there would be dropped by create() without an error.
        expect((new Appointment)->getFillable())
            ->toEqualCanonicalizing(array_values(array_diff(Schema::getColumnListing('appointments'), ['id'])));
    });

    it('asks for the date of birth with the browser date picker (user request 03.12.2026.)', function () {
        wizardAtDetails()
            ->assertSeeHtml('type="date" wire:model="person.date_of_birth" min="1900-01-01"')
            ->set('person', person(['date_of_birth' => now()->addDay()->toDateString()]))
            ->set('consent', true)
            ->set('turnstile', Turnstile::dummy())
            ->call('submit')
            ->assertHasErrors(['person.date_of_birth']);
    });

    it('validates the form and the extra questions', function () {
        $field = BookingField::factory()->create(['label' => 'Broj lijekova', 'type' => FieldType::Radio, 'options' => ['1–4', '5+'], 'is_required' => true]);

        wizardAtDetails()
            ->set('person', person(['date_of_birth' => '31.02.1980', 'phone' => '12', 'email' => 'nije-email']))
            ->set('answers', [$field->id => 'nešto drugo'])
            ->set('turnstile', Turnstile::dummy())
            ->call('submit')
            ->assertHasErrors(['person.date_of_birth', 'person.phone', 'person.email', 'consent', "answers.{$field->id}"])
            ->assertSet('step', 5);

        expect(Appointment::count())->toBe(0);
    });

    it('stores the answers', function () {
        $field = BookingField::factory()->create(['label' => 'Broj lijekova', 'type' => FieldType::Radio, 'options' => ['1–4', '5+'], 'is_required' => true]);

        wizardAtDetails()
            ->set('person', person())
            ->set('answers', [$field->id => '5+'])
            ->set('consent', true)
            ->set('turnstile', Turnstile::dummy())
            ->call('submit')
            ->assertHasNoErrors();

        expect(Appointment::sole()->custom_fields)->toBe([(string) $field->id => ['label' => 'Broj lijekova', 'value' => '5+']]);
    });

    it('accepts every field type answered field by field (as the browser sends them)', function () {
        $checkbox = BookingField::factory()->create(['label' => 'Pristajem', 'type' => FieldType::Checkbox, 'options' => null, 'is_required' => true]);
        $text = BookingField::factory()->create(['label' => 'Lijekovi', 'type' => FieldType::Text, 'options' => null, 'is_required' => true]);
        $area = BookingField::factory()->create(['label' => 'Napomena', 'type' => FieldType::Textarea, 'options' => null, 'is_required' => false]);
        $select = BookingField::factory()->create(['label' => 'Broj', 'type' => FieldType::Select, 'options' => ['1–4', '5+'], 'is_required' => true]);
        $radio = BookingField::factory()->create(['label' => 'Spol', 'type' => FieldType::Radio, 'options' => ['M', 'Ž'], 'is_required' => true]);
        $date = BookingField::factory()->create(['label' => 'Zadnji nalaz', 'type' => FieldType::Date, 'options' => null, 'is_required' => true]);

        wizardAtDetails()
            ->assertSee(['Pristajem', 'Lijekovi', 'Napomena', 'Broj', 'Spol', 'Zadnji nalaz'])
            ->set('person', person())
            ->set("answers.{$checkbox->id}", true)
            ->set("answers.{$text->id}", 'Andol')
            ->set("answers.{$select->id}", '5+')
            ->set("answers.{$radio->id}", 'Ž')
            ->set("answers.{$date->id}", '2027-01-15')
            ->set('consent', true)
            ->set('turnstile', Turnstile::dummy())
            ->call('submit')
            ->assertHasNoErrors()
            ->assertSet('step', 6);

        expect(Appointment::sole()->custom_fields)->toHaveCount(5);
    });

    it('requires Turnstile', function () {
        Turnstile::fake()->fail();

        wizardAtDetails()
            ->set('person', person())
            ->set('consent', true)
            ->set('turnstile', 'bad')
            ->call('submit')
            ->assertHasErrors(['turnstile']);

        expect(Appointment::count())->toBe(0);
    });

    it('checks Turnstile only when the rest of the form is valid (a token works once)', function () {
        Turnstile::fake()->fail();

        wizardAtDetails()
            ->set('person', person(['email' => 'nije-email']))
            ->set('consent', true)
            ->set('turnstile', 'token')
            ->call('submit')
            ->assertHasErrors(['person.email'])
            ->assertHasNoErrors(['turnstile'])
            ->assertSet('turnstile', 'token')
            ->assertNotDispatched('turnstile-reset');
    });

    it('asks for a new Turnstile token after a failed check', function () {
        Turnstile::fake()->fail();

        wizardAtDetails()
            ->set('person', person())
            ->set('consent', true)
            ->set('turnstile', 'bad')
            ->call('submit')
            ->assertHasErrors(['turnstile'])
            ->assertSet('turnstile', '')
            ->assertDispatched('turnstile-reset')
            ->assertSet('step', 5);
    });

    it('renders the Turnstile widget explicitly (step 5 appears without a page load)', function () {
        config(['services.turnstile.key' => 'site-key', 'services.turnstile.secret' => 'secret']);

        $this->get('/')->assertSee('render=explicit', false)->assertSee('bookingTurnstile', false);

        wizardAtDetails()
            ->assertSee('data-sitekey="site-key"', false)
            ->assertSee('bookingTurnstile($el, $wire)', false);
    });

    it('silently ignores bots that fill the honeypot', function () {
        wizardAtDetails()
            ->set('person', person())
            ->set('consent', true)
            ->set('website', 'http://spam.example')
            ->call('submit')
            ->assertSet('step', 6);

        expect(Appointment::count())->toBe(0)->and(Patient::count())->toBe(0);
    });

    it('limits bookings per IP', function () {
        foreach (range(1, BookingWizard::RATE_LIMIT) as $i) {
            RateLimiter::hit('booking:127.0.0.1', 3600);
        }

        wizardAtDetails()
            ->set('person', person())
            ->set('consent', true)
            ->set('turnstile', Turnstile::dummy())
            ->call('submit')
            ->assertHasErrors(['form']);

        expect(Appointment::count())->toBe(0);
    });

    it('goes back to the times when the slot was taken meanwhile', function () {
        $wizard = wizardAtDetails();

        Appointment::factory()->at('2027-03-01 09:00', $this->service)->create(['user_id' => $this->ana->id, 'location_id' => $this->location->id]);

        $wizard->set('person', person())
            ->set('consent', true)
            ->set('turnstile', Turnstile::dummy())
            ->call('submit')
            ->assertSet('step', 4)
            ->assertSet('notice', __('booking.time.taken'))
            ->assertDontSee('>09:00<', false);

        expect(Patient::count())->toBe(1); // only the other appointment's patient: ours was rolled back
    });

    it('shows only the message when online booking is off', function () {
        $settings = app(BookingSettings::class);
        $settings->online_booking_enabled = false;
        $settings->online_booking_message = 'Naručivanje samo telefonom.';
        $settings->save();

        $this->get('/')->assertOk()->assertSee('Naručivanje samo telefonom.')->assertDontSee('Gdje želite doći?');
    });

    it('lists a closed location with its message but does not open it', function () {
        $this->location->update(['online_booking_enabled' => false, 'online_booking_message' => 'Zatvoreno zbog radova.']);

        Livewire::test(BookingWizard::class)
            ->assertSee('Zatvoreno zbog radova.')
            ->call('chooseLocation', $this->location->id)
            ->assertStatus(404);
    });
});

describe('existing patients', function () {
    it('uses the patient with the same email and date of birth, without changing their data', function () {
        $existing = Patient::factory()->create(['first_name' => 'Marko', 'last_name' => 'Horvat', 'email' => 'marko@example.com', 'phone' => '098 111 222', 'date_of_birth' => '1980-05-04']);

        $created = app(BookOnline::class)($this->service, $this->location, CarbonImmutable::parse('2027-03-01 09:00', 'Europe/Zagreb'), person(['first_name' => 'Netko']));

        expect($created->appointment->patient_id)->toBe($existing->id)
            ->and(Patient::count())->toBe(1)
            ->and($existing->fresh()->first_name)->toBe('Marko')
            ->and($existing->fresh()->phone)->toBe('098 111 222');

        // different phone → waits on the PATIENT: pending field, tag, one comment (user request 05.12.2026.)
        $patient = $existing->fresh();
        $comment = Comment::sole();
        expect($patient->pending_phone)->toBe('091 234 5678')
            ->and($patient->pending_email)->toBeNull()
            ->and($patient->tagsWithType(Tag::TYPE_PATIENT)->pluck('name')->all())->toBe([Patient::CHECK_CONTACT_TAG])
            ->and($comment->commentable->is($patient))->toBeTrue()
            ->and($comment->body)->toContain('091 234 5678')->toContain('01.03.2027. 09:00')
            ->and($comment->user_id)->toBeNull()
            ->and($created->appointment->tagsWithType(Tag::TYPE_APPOINTMENT))->toBeEmpty();
    });

    it('notes the same different contact only once', function () {
        $existing = Patient::factory()->create(['email' => 'marko@example.com', 'phone' => '098 111 222', 'date_of_birth' => '1980-05-04']);

        $book = fn (string $time, array $person) => app(BookOnline::class)($this->service, $this->location, CarbonImmutable::parse("2027-03-01 {$time}", 'Europe/Zagreb'), person($person));

        $book('08:00', []);
        $book('08:30', ['phone' => '+385 91 234 5678']); // same number, other notation

        expect(Comment::count())->toBe(1)
            ->and($existing->fresh()->tagsWithType(Tag::TYPE_PATIENT))->toHaveCount(1);

        // A third, again different contact is new information (the first two
        // are confirmed meanwhile: max 2 unconfirmed bookings per email).
        Appointment::query()->update(['status' => AppointmentStatus::Booked->value]);
        $book('09:00', ['phone' => '095 999 888']);

        expect(Comment::count())->toBe(2)
            ->and($existing->fresh()->pending_phone)->toBe('095 999 888');
    });

    it('matches by phone and date of birth too, but not by name alone', function () {
        $byPhone = Patient::factory()->create(['email' => 'stari@example.com', 'phone' => '+385 91 234 5678', 'date_of_birth' => '1980-05-04']);
        Patient::factory()->create(['first_name' => 'Marko', 'last_name' => 'Horvat', 'email' => 'drugi@example.com', 'phone' => '099 000 000', 'date_of_birth' => '1980-05-04']);

        $created = app(BookOnline::class)($this->service, $this->location, CarbonImmutable::parse('2027-03-01 09:00', 'Europe/Zagreb'), person());

        expect($created->appointment->patient_id)->toBe($byPhone->id);
    });

    it('creates a new patient when the date of birth differs', function () {
        Patient::factory()->create(['email' => 'marko@example.com', 'date_of_birth' => '1990-01-01']);

        app(BookOnline::class)($this->service, $this->location, CarbonImmutable::parse('2027-03-01 09:00', 'Europe/Zagreb'), person());

        expect(Patient::count())->toBe(2)->and(Comment::count())->toBe(0);
    });

    it('accepts at most two unconfirmed bookings per email, answering the same', function () {
        foreach (['08:00', '08:30'] as $time) {
            app(BookOnline::class)($this->service, $this->location, CarbonImmutable::parse("2027-03-01 {$time}", 'Europe/Zagreb'), person());
        }

        wizardAtDetails()
            ->set('person', person())
            ->set('consent', true)
            ->set('turnstile', Turnstile::dummy())
            ->call('submit')
            ->assertHasNoErrors()
            ->assertSet('step', 6);

        expect(Appointment::count())->toBe(2);
    });
});

describe('links', function () {
    beforeEach(function () {
        $this->created = app(BookOnline::class)($this->service, $this->location, CarbonImmutable::parse('2027-03-01 09:00', 'Europe/Zagreb'), person());
        $this->appointment = $this->created->appointment;
    });

    it('shows the verification page without changing anything', function () {
        $this->get('/potvrda/'.$this->created->verificationToken)
            ->assertOk()
            ->assertSee('Potvrđujem rezervaciju')
            ->assertSee('01.03.2027.')
            ->assertSee('09:00–09:30')
            ->assertHeader('Referrer-Policy', 'no-referrer');

        expect($this->appointment->fresh()->status)->toBe(AppointmentStatus::PendingVerification);
    });

    it('verifies with POST and leads to the manage page with a new manage token', function () {
        Event::fake([AppointmentStatusChanged::class]);
        $oldManageHash = $this->appointment->manage_token_hash;

        $response = $this->post('/potvrda/'.$this->created->verificationToken);

        $a = $this->appointment->fresh();
        expect($a->status)->toBe(AppointmentStatus::Booked)
            ->and($a->verified_at)->not->toBeNull()
            ->and($a->manage_token_hash)->not->toBe($oldManageHash);

        // The plain token is not in the event (queued listeners would store it).
        Event::assertDispatched(AppointmentStatusChanged::class, fn ($e) => $e->to === AppointmentStatus::Booked
            && ! array_key_exists('manage_token', $e->context));

        $manageToken = $a->manage_token_encrypted;
        expect(Token::hash($manageToken))->toBe($a->manage_token_hash);
        $response->assertRedirect(route('appointment.manage', $manageToken));

        // second click
        $this->get('/potvrda/'.$this->created->verificationToken)->assertSee('Rezervacija je već potvrđena.');
    });

    it('rejects an expired verification link', function () {
        $this->travel(2)->hours();

        $this->get('/potvrda/'.$this->created->verificationToken)->assertSee('Rezervacija je istekla.');
        $this->post('/potvrda/'.$this->created->verificationToken)->assertSee('Rezervacija je istekla.');

        expect($this->appointment->fresh()->status)->toBe(AppointmentStatus::PendingVerification);
    });

    it('answers 404 for unknown tokens', function () {
        $this->get('/potvrda/'.str_repeat('a', 64))->assertNotFound();
        $this->get('/termin/'.str_repeat('a', 64))->assertNotFound();
        $this->get('/termin/nije-token')->assertNotFound();
    });

    it('lets the patient confirm and cancel on the manage page', function () {
        app(BookingSettings::class)->fill(['confirm_window_hours' => 0])->save(); // any time
        $token = verifyLink($this->created->verificationToken);

        $this->get("/termin/{$token}")->assertOk()->assertSee('Potvrđujem dolazak')->assertSee('Otkazujem termin');

        $this->post("/termin/{$token}/potvrdi")->assertRedirect("/termin/{$token}");
        expect($this->appointment->fresh()->status)->toBe(AppointmentStatus::PatientConfirmed);

        $this->post("/termin/{$token}/otkazi")->assertRedirect("/termin/{$token}");
        $a = $this->appointment->fresh();
        expect($a->status)->toBe(AppointmentStatus::Cancelled)
            ->and($a->cancelled_by->value)->toBe('patient');
    });

    it('offers the appointment as an .ics file on the manage page (user request 05.12.2026.)', function () {
        $token = verifyLink($this->created->verificationToken);

        $this->get("/termin/{$token}")->assertSee('Dodaj u kalendar')->assertSee("/termin/{$token}/kalendar.ics");

        $response = $this->get("/termin/{$token}/kalendar.ics")
            ->assertOk()
            ->assertHeader('Content-Type', 'text/calendar; charset=utf-8')
            ->assertHeader('Content-Disposition', 'attachment; filename="termin.ics"')
            ->assertHeader('Cache-Control', 'no-store, private');

        $ics = $response->getContent();
        $person = person();

        // Same UID as the mail attachment; time in UTC (09:00 Zagreb = 08:00Z).
        expect($ics)->toContain('UID:appointment-'.$this->appointment->id.'@')
            ->toContain('DTSTART:20270301T080000Z')
            ->toContain('SUMMARY:'.$this->service->name)
            ->not->toContain($person['first_name'])
            ->not->toContain($person['last_name'])
            ->not->toContain($person['email']);
    });

    it('does not offer the .ics for a cancelled appointment or an unknown token', function () {
        $token = verifyLink($this->created->verificationToken);
        $this->post("/termin/{$token}/otkazi");

        $this->get("/termin/{$token}")->assertDontSee('Dodaj u kalendar');
        $this->get("/termin/{$token}/kalendar.ics")->assertNotFound();
        $this->get('/termin/'.str_repeat('a', 64).'/kalendar.ics')->assertNotFound();
        // The verification token is not a manage token.
        $this->get('/termin/'.$this->created->verificationToken.'/kalendar.ics')->assertNotFound();
    });

    it('does not cancel online after the deadline', function () {
        $token = verifyLink($this->created->verificationToken);

        $this->travelTo(CarbonImmutable::parse('2027-02-28 12:00', 'Europe/Zagreb')); // < 24 h before

        $this->get("/termin/{$token}")->assertSee('nazovite 01 234 5678')->assertDontSee('Otkazujem termin');
        $this->post("/termin/{$token}/otkazi");

        expect($this->appointment->fresh()->status)->toBe(AppointmentStatus::Booked);
    });

    it('opens online confirmation only N hours before, cancel and calendar stay (user request 11.12.2026.)', function () {
        app(BookingSettings::class)->fill(['confirm_window_hours' => 48])->save();
        $token = verifyLink($this->created->verificationToken); // "now" is a week before the 01.03.2027. 09:00 appointment

        $this->get("/termin/{$token}")
            ->assertDontSee('Potvrđujem dolazak')
            ->assertSee('Važno: dolazak trebate potvrditi.')
            ->assertSee('27.02.2027. 09:00 poslat ćemo vam podsjetnik mailom. Dolazak potvrdite klikom na link u tom mailu.')
            ->assertSee('Otkazujem termin')
            ->assertSee('Dodaj u kalendar');

        $this->post("/termin/{$token}/potvrdi")->assertRedirect("/termin/{$token}");
        expect($this->appointment->fresh()->status)->toBe(AppointmentStatus::Booked);

        $this->travelTo(CarbonImmutable::parse('2027-02-27 09:00', 'Europe/Zagreb')); // exactly 48 h before
        $this->get("/termin/{$token}")->assertSee('Potvrđujem dolazak')->assertSee('Važno: dolazak trebate potvrditi.')->assertDontSee('poslat ćemo vam podsjetnik');

        $this->post("/termin/{$token}/potvrdi");
        expect($this->appointment->fresh()->status)->toBe(AppointmentStatus::PatientConfirmed);
        $this->get("/termin/{$token}")->assertDontSee('Važno: dolazak trebate potvrditi.');
    });

    it('expires the link a day after the appointment', function () {
        $token = verifyLink($this->created->verificationToken);

        $this->travelTo(CarbonImmutable::parse('2027-03-02 10:00', 'Europe/Zagreb'));

        $this->get("/termin/{$token}")->assertSee('Termin je prošao.');
    });
});

it('expires unconfirmed bookings', function () {
    $created = app(BookOnline::class)($this->service, $this->location, CarbonImmutable::parse('2027-03-01 09:00', 'Europe/Zagreb'), person());

    $this->artisan('booking:expire-pending')->expectsOutput('Isteklo: 0');

    $this->travel(61)->minutes();
    $this->artisan('booking:expire-pending')->expectsOutput('Isteklo: 1');

    expect($created->appointment->fresh()->status)->toBe(AppointmentStatus::Expired);
});
