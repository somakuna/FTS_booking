<?php

use App\Models\Location;
use App\Models\ScheduleException;
use App\Models\Service;
use App\Models\User;
use App\Models\WorkSchedule;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\Models\Activity;

it('logs changes on every base model', function (Model $model) {
    expect(Activity::query()->forSubject($model)->forEvent('created')->exists())->toBeTrue();
})->with([
    'user' => fn () => User::factory()->create(),
    'location' => fn () => Location::factory()->create(),
    'service' => fn () => Service::factory()->create(),
    'work schedule' => fn () => WorkSchedule::factory()->create(),
    'schedule exception' => fn () => ScheduleException::factory()->create(),
]);

it('logs only changed attributes with the acting user', function () {
    $this->actingAs($admin = User::factory()->create());
    $location = Location::factory()->create(['name' => 'Staro ime']);

    $location->update(['name' => 'Novo ime']);

    $activity = Activity::query()->forSubject($location)->forEvent('updated')->latest('id')->first();

    expect($activity->causer_id)->toBe($admin->id)
        ->and($activity->attribute_changes['attributes'])->toBe(['name' => 'Novo ime'])
        ->and($activity->attribute_changes['old'])->toBe(['name' => 'Staro ime'])
        ->and($location->fresh()->slug)->toBe('staro-ime'); // slug stays stable (public URLs)
});

it('never writes passwords or MFA secrets to the activity log', function () {
    $user = User::factory()->create();

    $user->update(['password' => 'nova-tajna-lozinka-123']);
    $user->saveAppAuthenticationSecret('JBSWY3DPEHPK3PXP');
    $user->forceFill(['remember_token' => 'abc'])->save();

    $logged = Activity::query()->forSubject($user)->get();
    $json = $logged->pluck('attribute_changes')->toJson();

    $passwordChange = $logged->first(
        fn (Activity $a) => $a->event === 'updated' && array_key_exists('password', $a->attribute_changes['attributes'] ?? [])
    );

    expect($json)->not->toContain('JBSWY3DPEHPK3PXP')
        ->and($json)->not->toContain('$2y$')
        ->and($json)->not->toContain('remember_token')
        ->and($passwordChange->attribute_changes['attributes']['password'])->toBe(User::REDACTED)
        ->and($passwordChange->attribute_changes['old']['password'])->toBe(User::REDACTED);
});
