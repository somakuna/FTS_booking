<?php

use App\Enums\AppointmentStatus;
use App\Filament\Pages\Auth\EditProfile;
use App\Models\Appointment;
use App\Models\Location;
use App\Models\Patient;
use App\Models\Service;
use App\Models\User;
use Carbon\CarbonImmutable;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

/**
 * Calendar subscription for the phone (user request 04.12.2026., option 1:
 * ICS link; docs/06-admin.md → Pretplata na kalendar).
 */
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-02-22 08:00', 'Europe/Zagreb'));
    $this->ana = User::factory()->create(['name' => 'Ana']);
    $this->service = Service::factory()->create(['name' => 'Prvi pregled', 'duration_minutes' => 30]);
    $this->location = Location::factory()->create(['name' => 'Siget', 'address' => 'Siget 1, Zagreb']);
    $this->patient = Patient::factory()->create(['first_name' => 'Marko', 'last_name' => 'Horvat', 'email' => 'marko@example.com', 'phone' => '091 234 5678']);
});

function feedAppointment(string $start, array $attributes = []): Appointment
{
    return Appointment::factory()->at($start, test()->service)->create([
        'user_id' => test()->ana->id,
        'location_id' => test()->location->id,
        'patient_id' => test()->patient->id,
        ...$attributes,
    ]);
}

it('serves my appointments without any patient data', function () {
    $a = feedAppointment('2027-03-01 09:00');
    feedAppointment('2027-03-01 10:00', ['user_id' => User::factory()->create()->id]); // someone else's
    $token = $this->ana->regenerateCalendarFeed();

    $response = $this->get("/kalendar/{$token}.ics")
        ->assertOk()
        ->assertHeader('Content-Type', 'text/calendar; charset=utf-8')
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    $ics = $response->getContent();

    expect($ics)->toStartWith("BEGIN:VCALENDAR\r\n")
        ->and(substr_count($ics, 'BEGIN:VEVENT'))->toBe(1)
        ->and($ics)->toContain("UID:staff-appointment-{$a->id}@")
        ->and($ics)->toContain('DTSTART:20270301T080000Z') // 09:00 Zagreb
        ->and($ics)->toContain('SUMMARY:Prvi pregled · Siget')
        ->and($ics)->toContain('LOCATION:Siget\, Siget 1\, Zagreb')
        ->and(str_replace("\r\n ", '', $ics))->toContain("/admin/termini/{$a->id}")
        ->and($ics)->not->toContain('Horvat')
        ->and($ics)->not->toContain('Marko')
        ->and($ics)->not->toContain('marko@example.com')
        ->and($ics)->not->toContain('234 5678');

    // no session started, no cookies for Google/Apple
    expect($response->headers->getCookies())->toBe([]);
});

it('leaves out cancelled, expired and far appointments and marks pending ones', function () {
    feedAppointment('2027-03-01 09:00')->transitionTo(AppointmentStatus::Cancelled);
    feedAppointment('2027-03-01 10:00', ['status' => AppointmentStatus::Expired]);
    feedAppointment('2027-08-01 10:00'); // > 90 days ahead
    feedAppointment('2027-01-01 10:00'); // > 30 days back
    feedAppointment('2027-03-02 09:00')->forceFill(['status' => AppointmentStatus::PendingVerification])->saveQuietly();
    $token = $this->ana->regenerateCalendarFeed();

    $ics = $this->get("/kalendar/{$token}.ics")->assertOk()->getContent();

    expect(substr_count($ics, 'BEGIN:VEVENT'))->toBe(1)
        ->and($ics)->toContain('SUMMARY:Prvi pregled · Siget (čeka potvrdu)')
        ->and($ics)->toContain('STATUS:TENTATIVE');
});

it('answers 404 for an unknown, replaced or disabled link and an inactive user', function () {
    $old = $this->ana->regenerateCalendarFeed();
    $new = $this->ana->regenerateCalendarFeed();

    $this->get('/kalendar/'.str_repeat('a', 64).'.ics')->assertNotFound();
    $this->get("/kalendar/{$old}.ics")->assertNotFound();
    $this->get("/kalendar/{$new}.ics")->assertOk();

    $this->ana->update(['is_active' => false]);
    $this->get("/kalendar/{$new}.ics")->assertNotFound();

    $this->ana->update(['is_active' => true]);
    $this->ana->disableCalendarFeed();
    $this->get("/kalendar/{$new}.ics")->assertNotFound();
});

it('stores only a hash and an encrypted copy, and keeps the token out of the activity log', function () {
    $token = $this->ana->regenerateCalendarFeed();
    $row = DB::table('users')->find($this->ana->id);

    expect($row->calendar_feed_token_hash)->toBe(hash('sha256', $token))
        ->and($row->calendar_feed_token_encrypted)->not->toContain($token)
        ->and($this->ana->fresh()->calendarFeedUrl())->toEndWith("/kalendar/{$token}.ics")
        ->and($this->ana->toArray())->not->toHaveKey('calendar_feed_token_encrypted')
        ->and(Activity::query()->get()->pluck('attribute_changes')->toJson())->not->toContain('calendar_feed');
});

it('is set up in the profile, not above the calendar (user request 04.12.2026.)', function () {
    $this->actingAs($this->ana);

    $this->get('/admin/moj-kalendar')->assertOk()->assertDontSee('Pretplata na mobitelu');
    $this->get('/admin/profile')->assertOk()->assertSee('Pretplata na kalendar (mobitel)');

    Livewire::test(EditProfile::class)
        ->assertDontSee('Isključi pretplatu')
        ->callAction(TestAction::make('regenerateCalendarFeed')->schemaComponent(null, 'content'))
        ->assertNotified('Link je napravljen');

    $url = $this->ana->fresh()->calendarFeedUrl();
    expect($url)->not->toBeNull();
    $this->get(parse_url($url, PHP_URL_PATH))->assertOk();

    Livewire::test(EditProfile::class)
        ->assertSee($url)
        ->callAction(TestAction::make('regenerateCalendarFeed')->schemaComponent(null, 'content'))
        ->assertNotified('Napravljen je novi link');

    expect($this->ana->fresh()->calendarFeedUrl())->not->toBe($url);
    $this->get(parse_url($url, PHP_URL_PATH))->assertNotFound();

    Livewire::test(EditProfile::class)
        ->callAction(TestAction::make('disableCalendarFeed')->schemaComponent(null, 'content'))
        ->assertNotified('Pretplata je isključena');

    expect($this->ana->fresh()->calendarFeedUrl())->toBeNull();
});

it('has a button on the profile back to the start page (user request 14.12.2026.)', function () {
    $this->actingAs($this->ana);

    Livewire::test(EditProfile::class)
        ->assertActionVisible('home')
        ->assertActionHasUrl('home', url('/admin'))
        ->assertSee('Natrag na početnu');
});
