<?php

use App\Models\Appointment;
use App\Models\Patient;
use App\Models\Tag;

it('tags appointments and patients with separate tag types', function () {
    $appointment = Appointment::factory()->create();
    $patient = $appointment->patient;

    $appointment->attachTag('Prvi pregled', Tag::TYPE_APPOINTMENT);
    $patient->attachTag('Polifarmacija', Tag::TYPE_PATIENT);

    expect($appointment->tagsWithType(Tag::TYPE_APPOINTMENT)->pluck('name')->all())->toBe(['Prvi pregled'])
        ->and($patient->tagsWithType(Tag::TYPE_PATIENT)->pluck('name')->all())->toBe(['Polifarmacija'])
        ->and(Tag::getWithType(Tag::TYPE_PATIENT)->pluck('name')->all())->toBe(['Polifarmacija'])
        ->and(Appointment::withAnyTags(['Prvi pregled'], Tag::TYPE_APPOINTMENT)->pluck('id')->all())->toBe([$appointment->id])
        ->and(Patient::withAnyTags(['Polifarmacija'], Tag::TYPE_PATIENT)->pluck('id')->all())->toBe([$patient->id]);
});

it('stores a colour per tag', function () {
    $tag = Tag::findOrCreate('Hitno', Tag::TYPE_APPOINTMENT);
    $tag->update(['color' => '#dc2626']);

    expect(Tag::findFromString('Hitno', Tag::TYPE_APPOINTMENT)->color)->toBe('#dc2626')
        ->and(Tag::findFromString('Hitno', Tag::TYPE_APPOINTMENT))->toBeInstanceOf(Tag::class);
});
