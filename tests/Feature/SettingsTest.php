<?php

use App\Models\User;
use App\Settings\BookingSettings;
use App\Settings\ClinicSettings;
use Spatie\Activitylog\Models\Activity;

it('has the default booking rules', function () {
    $settings = app(BookingSettings::class);

    expect($settings->slot_step_minutes)->toBe(15)
        ->and($settings->min_booking_notice_hours)->toBe(24)
        ->and($settings->min_cancel_notice_hours)->toBe(24)
        ->and($settings->max_booking_days)->toBe(60)
        ->and($settings->verification_ttl_minutes)->toBe(60)
        ->and($settings->online_booking_enabled)->toBeTrue()
        ->and($settings->online_booking_paused_from)->toBeNull()
        ->and($settings->daily_agenda_time)->toBe('06:30')
        ->and($settings->staff_assignment)->toBe('previous_staff');
});

it('has the default clinic details', function () {
    $settings = app(ClinicSettings::class);

    expect($settings->name)->toBe('Farmakoterapijsko savjetovalište')
        ->and($settings->retention_years)->toBe(5)
        ->and($settings->email)->toBeNull();
});

it('persists changed settings', function () {
    $settings = app(BookingSettings::class);
    $settings->max_booking_days = 90;
    $settings->save();

    expect(app(BookingSettings::class)->refresh()->max_booking_days)->toBe(90);
});

it('writes only changed settings to the activity log', function () {
    $this->actingAs($admin = User::factory()->create());

    $settings = app(BookingSettings::class);
    $settings->max_booking_days = 90;
    $settings->online_booking_enabled = false;
    $settings->save();

    $activity = Activity::query()->inLog('settings')->latest('id')->first();

    expect($activity->description)->toBe('booking')
        ->and($activity->causer_id)->toBe($admin->id)
        ->and($activity->attribute_changes['attributes'])->toBe(['max_booking_days' => 90, 'online_booking_enabled' => false])
        ->and($activity->attribute_changes['old'])->toBe(['max_booking_days' => 60, 'online_booking_enabled' => true]);
});

it('does not log a save without changes', function () {
    app(ClinicSettings::class)->save();

    expect(Activity::query()->inLog('settings')->count())->toBe(0);
});
