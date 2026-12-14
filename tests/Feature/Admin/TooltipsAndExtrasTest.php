<?php

use App\Enums\FieldType;
use App\Filament\Pages\GeneralSettings;
use App\Filament\Resources\Appointments\Pages\BookAppointment;
use App\Filament\Resources\BookingFields\Pages\CreateBookingField;
use App\Filament\Resources\EmailTemplates\Pages\CreateEmailTemplate;
use App\Filament\Resources\Locations\Pages\CreateLocation;
use App\Filament\Resources\Patients\Pages\CreatePatient;
use App\Filament\Resources\ScheduleExceptions\Pages\CreateScheduleException;
use App\Filament\Resources\Services\Pages\CreateService;
use App\Filament\Resources\Tags\Pages\CreateTag;
use App\Filament\Resources\Tags\Pages\EditTag;
use App\Filament\Resources\Tags\Pages\ListTags;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\WorkSchedules\Pages\CreateWorkSchedule;
use App\Models\Appointment;
use App\Models\BookingField;
use App\Models\Patient;
use App\Models\Service;
use App\Models\Tag;
use App\Models\User;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Hidden;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
});

/*
 * Every option explains itself with a tooltip (description + example).
 */
it('has a tooltip on every field', function (string $page) {
    $fields = collect(Livewire::test($page)->instance()->form->getFlatFields(withHidden: true))
        ->reject(fn (Field $field) => $field instanceof Hidden);

    $missing = $fields
        ->filter(fn (Field $field) => blank($field->getHintIconTooltip()))
        ->keys()
        ->all();

    expect($fields)->not->toBeEmpty()
        ->and($missing)->toBe([]);
})->with([
    'lokacija' => CreateLocation::class,
    'usluga' => CreateService::class,
    'osoblje' => CreateUser::class,
    'raspored' => CreateWorkSchedule::class,
    'iznimka' => CreateScheduleException::class,
    'opće postavke' => GeneralSettings::class,
    'pacijent' => CreatePatient::class,
    'novi termin' => BookAppointment::class,
    'dodatno polje' => CreateBookingField::class,
    'tag' => CreateTag::class,
    'predložak maila' => CreateEmailTemplate::class,
]);

it('takes the "?" icons out of the Tab order on every admin page (user request 14.12.2026.)', function () {
    $this->get('/admin/tagovi')->assertOk()->assertSee('data-fts-hint-icons-no-tab', false);
});

it('keeps picker dates as plain Y-m-d', function () {
    $this->travelTo('2027-02-22 08:00');

    Livewire::test(BookAppointment::class)->assertSchemaStateSet(['date' => '2027-02-22']);
});

describe('settings extras', function () {
    it('opens the tag and extra field pages', function () {
        $this->get('/admin/tagovi')->assertOk();
        $this->get('/admin/dodatna-polja')->assertOk();
        $this->get('/admin/dodatna-polja/create')->assertOk();
    });

    it('creates a tag and changes its colour', function () {
        Livewire::test(CreateTag::class)
            ->fillForm(['name' => 'Hitno', 'type' => Tag::TYPE_APPOINTMENT, 'color' => '#dc2626'])
            ->call('create')
            ->assertHasNoFormErrors();

        $tag = Tag::findFromString('Hitno', Tag::TYPE_APPOINTMENT);
        expect($tag->color)->toBe('#dc2626');

        Livewire::test(EditTag::class, ['record' => $tag->id])
            ->fillForm(['color' => '#16a34a'])
            ->call('save')
            ->assertHasNoFormErrors();

        expect($tag->fresh()->color)->toBe('#16a34a');
    });

    it('deletes a mistyped tag (soft) and changes "Vrijedi za" only while unused (user request 14.12.2026.)', function () {
        $patient = Patient::factory()->create();
        $patient->attachTag('Polifarmacja', Tag::TYPE_PATIENT);
        $wrong = Tag::findFromString('Polifarmacja', Tag::TYPE_PATIENT);
        $unused = Tag::findOrCreate('Kontrola', Tag::TYPE_APPOINTMENT);

        Livewire::test(EditTag::class, ['record' => $wrong->id])
            ->assertFormFieldDisabled('type')
            ->assertSee('Tag je na zapisima (1)');

        Livewire::test(EditTag::class, ['record' => $unused->id])
            ->assertFormFieldEnabled('type')
            ->fillForm(['type' => Tag::TYPE_PATIENT])
            ->call('save')
            ->assertHasNoFormErrors();
        expect($unused->fresh()->type)->toBe(Tag::TYPE_PATIENT);

        Livewire::test(EditTag::class, ['record' => $wrong->id])->callAction('delete');

        expect($wrong->fresh()->trashed())->toBeTrue()
            ->and($patient->fresh()->tags)->toBeEmpty()
            ->and(Tag::getWithType(Tag::TYPE_PATIENT)->pluck('name')->all())->toBe(['Kontrola']);

        // The edit page still opens for restoring.
        Livewire::test(EditTag::class, ['record' => $wrong->id])->callAction('restore');
        expect($patient->fresh()->tags->pluck('name')->all())->toBe(['Polifarmacja']);
    });

    it('makes a new tag when a deleted name is typed again, and lists deleted tags under the filter', function () {
        $wrong = Tag::findOrCreate('Kontrola', Tag::TYPE_APPOINTMENT);
        $wrong->delete();

        $patient = Patient::factory()->create();
        $patient->attachTag('Kontrola', Tag::TYPE_PATIENT);
        $new = Tag::findFromString('Kontrola', Tag::TYPE_PATIENT);

        expect($new->id)->not->toBe($wrong->id)
            ->and($new->type)->toBe(Tag::TYPE_PATIENT)
            ->and($wrong->fresh()->trashed())->toBeTrue();

        Livewire::test(ListTags::class)
            ->assertCanSeeTableRecords([$new])
            ->assertCanNotSeeTableRecords([$wrong])
            ->filterTable('trashed', false)
            ->assertCanSeeTableRecords([$wrong]);
    });

    it('locks "Vrijedi za" also for a tag used on an appointment', function () {
        $appointment = Appointment::factory()->create();
        $appointment->attachTag('Hitno', Tag::TYPE_APPOINTMENT);

        Livewire::test(EditTag::class, ['record' => Tag::findFromString('Hitno', Tag::TYPE_APPOINTMENT)->id])
            ->assertFormFieldDisabled('type')
            ->assertSee('Tag je na zapisima (1)');
    });

    it('creates an extra question limited to one service', function () {
        $service = Service::factory()->create();

        Livewire::test(CreateBookingField::class)
            ->fillForm([
                'label' => 'Koliko lijekova uzimate?',
                'type' => FieldType::Radio->value,
                'options' => ['1–4', '5–9', '10 ili više'],
                'applies_to_all_services' => false,
                'services' => [$service->id],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $field = BookingField::sole();

        expect($field->options)->toBe(['1–4', '5–9', '10 ili više'])
            ->and($field->services->pluck('id')->all())->toBe([$service->id])
            ->and(BookingField::query()->forService($service)->count())->toBe(1)
            ->and(BookingField::query()->forService(Service::factory()->create())->count())->toBe(0);
    });

    it('requires options for choice questions', function () {
        Livewire::test(CreateBookingField::class)
            ->fillForm(['label' => 'Pušite li?', 'type' => FieldType::Select->value])
            ->call('create')
            ->assertHasFormErrors(['options' => 'required']);
    });
});
