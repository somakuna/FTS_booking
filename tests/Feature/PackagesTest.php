<?php

use Illuminate\Support\Facades\Schema;
use ParagonIE\CipherSweet\CipherSweet;
use ParagonIE\CipherSweet\EncryptedField;
use Yasumi\Yasumi;

it('creates the package tables', function (string $table) {
    expect(Schema::hasTable($table))->toBeTrue();
})->with(['activity_log', 'blind_indexes', 'tags', 'taggables', 'settings']);

it('encrypts and decrypts with CipherSweet', function () {
    $field = new EncryptedField(app(CipherSweet::class), 'patients', 'last_name');

    [$ciphertext] = $field->prepareForStorage('Kovačić');

    expect($ciphertext)->not->toContain('Kovačić')
        ->and($field->decryptValue($ciphertext))->toBe('Kovačić');
});

it('knows Croatian movable holidays', function () {
    $holidays = Yasumi::create('Croatia', 2027);

    expect($holidays->getHoliday('easterMonday')->format('Y-m-d'))->toBe('2027-03-29')
        ->and($holidays->getHoliday('corpusChristi')->format('Y-m-d'))->toBe('2027-05-27');
});

it('reads Turnstile keys from services config', function () {
    config(['services.turnstile.key' => 'site', 'services.turnstile.secret' => 'secret']);

    expect(config('services.turnstile'))->toBe(['key' => 'site', 'secret' => 'secret']);
});

it('translates third-party package strings to Croatian', function () {
    expect(__('cloudflare-turnstile::errors.missing-input-response'))->toBe('Potvrdite sigurnosnu provjeru.')
        ->and(__('guava-calendar::translations.heading'))->toBe('Kalendar');
});
