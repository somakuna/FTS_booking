<?php

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;

it('stores appointment times in UTC whatever the input timezone', function () {
    $appointment = Appointment::factory()->at(CarbonImmutable::parse('2027-07-01 09:00', 'Europe/Zagreb'))->create();

    $raw = DB::table('appointments')->where('id', $appointment->id)->value('starts_at');

    expect(substr($raw, 0, 16))->toBe('2027-07-01 07:00')
        ->and($appointment->fresh()->starts_at->timezoneName)->toBe('UTC')
        ->and($appointment->fresh()->starts_at->setTimezone('Europe/Zagreb')->format('H:i'))->toBe('09:00');
});

it('finds occupying appointments', function () {
    $now = CarbonImmutable::parse('2027-07-01 08:00', 'UTC');
    $user = User::factory()->create();
    $make = fn (array $attributes) => Appointment::factory()->create(['user_id' => $user->id, ...$attributes]);

    $booked = $make(['status' => AppointmentStatus::Booked]);
    $make(['status' => AppointmentStatus::Cancelled]);
    $make(['status' => AppointmentStatus::Expired]);
    $pending = $make(['status' => AppointmentStatus::PendingVerification, 'verification_expires_at' => $now->addMinute()]);
    $make(['status' => AppointmentStatus::PendingVerification, 'verification_expires_at' => $now]);

    expect(Appointment::occupying($now)->pluck('id')->sort()->values()->all())->toBe([$booked->id, $pending->id]);
});

it('keeps custom fields encrypted and out of the activity log', function () {
    $appointment = Appointment::factory()->create(['custom_fields' => ['1' => ['label' => 'Lijekovi', 'value' => 'Varfarin']]]);

    $raw = DB::table('appointments')->where('id', $appointment->id)->value('custom_fields');
    $log = Activity::query()->forSubject($appointment)->get()->pluck('attribute_changes')->toJson();

    expect($raw)->not->toContain('Varfarin')
        ->and($appointment->fresh()->custom_fields['1']['value'])->toBe('Varfarin')
        ->and($log)->not->toContain('Varfarin')
        ->and($log)->toContain('custom_fields');
});
