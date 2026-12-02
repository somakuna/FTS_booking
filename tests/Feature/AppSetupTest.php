<?php

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;

it('keeps the application timezone in UTC', function () {
    expect(config('app.timezone'))->toBe('UTC')
        ->and(date_default_timezone_get())->toBe('UTC');
});

it('uses Europe/Zagreb as the booking timezone', function () {
    expect(config('booking.timezone'))->toBe('Europe/Zagreb');
});

it('creates immutable dates by default', function () {
    expect(Date::now())->toBeInstanceOf(CarbonImmutable::class)
        ->and(now())->toBeInstanceOf(CarbonImmutable::class);
});

it('uses Croatian as the default locale', function () {
    expect(app()->getLocale())->toBe('hr')
        ->and(__('validation.required', ['attribute' => 'email']))
        ->toBe('Polje email je obavezno.');
});

it('serves the home page', function () {
    $this->get('/')->assertOk();
});
