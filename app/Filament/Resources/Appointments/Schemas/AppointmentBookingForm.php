<?php

namespace App\Filament\Resources\Appointments\Schemas;

use App\Actions\Appointments\CreateAppointment;
use App\Enums\AppointmentSource;
use App\Enums\FieldType;
use App\Exceptions\SlotTakenException;
use App\Filament\Forms\TimeSelect;
use App\Filament\Resources\Patients\Schemas\PatientForm;
use App\Filament\Support\Tags;
use App\Models\Appointment;
use App\Models\BookingField;
use App\Models\Location;
use App\Models\Patient;
use App\Models\Service;
use App\Models\Tag;
use App\Models\User;
use App\Services\Availability\AvailabilityService;
use App\Services\Availability\Slot;
use App\Services\Patients\PatientSearch;
use App\Support\LocalDateTime;
use Carbon\CarbonImmutable;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Builder;

/**
 * Manual booking by staff (docs/06-admin.md → Ručni unos termina).
 * Free slots come from AvailabilityService (staff mode: schedule and
 * occupancy, no public rules); saving goes through CreateAppointment.
 */
class AppointmentBookingForm
{
    /**
     * @return list<Component>
     */
    public static function components(): array
    {
        return [
            Section::make('Pacijent')->schema([
                self::patientSelect(),
            ]),
            Section::make('Termin')->schema([
                Grid::make(3)->schema([
                    Select::make('location_id')
                        ->tip('Gdje će termin biti; nude se samo usluge te lokacije. Primjer: Centar.')
                        ->label('Lokacija')
                        ->options(fn () => Location::query()->active()->orderBy('sort')->pluck('name', 'id'))
                        ->required()
                        ->live()
                        ->afterStateUpdated(fn (Set $set) => $set('slot', null)),
                    Select::make('service_id')
                        ->tip('Vrsta posjete; određuje trajanje. Primjer: Prvi pregled (45 min).')
                        ->label('Usluga')
                        ->options(fn (Get $get) => self::serviceOptions($get('location_id')))
                        ->required()
                        ->live()
                        ->afterStateUpdated(fn (Set $set) => $set('slot', null)),
                    Select::make('user_id')
                        ->tip('Djelatnik koji obavlja uslugu; slobodni termini su iz njegovog rasporeda. Primjer: Ana.')
                        ->label('Djelatnik')
                        ->options(fn (Get $get) => self::userOptions($get('service_id')))
                        ->required()
                        ->live()
                        ->afterStateUpdated(fn (Set $set) => $set('slot', null)),
                ]),
                Grid::make(4)->schema([
                    DatePicker::make('date')
                        ->tip('Dan termina. Primjer: 01.03.2027.')
                        ->label('Datum')
                        ->required()
                        ->default(fn () => CarbonImmutable::now(config('booking.timezone'))->toDateString())
                        ->live()
                        ->afterStateUpdated(fn (Set $set) => $set('slot', null)),
                    // Shorter (or longer) than the service, user request 17.12.2026.
                    TextInput::make('duration')
                        ->tip('Koliko će termin trajati, ako drukčije od usluge; prazno = trajanje usluge. Kraći termin ostavlja ostatak vremena slobodnim. Primjer: 40 umjesto 90.')
                        ->label('Trajanje (min)')
                        ->integer()
                        ->minValue(5)
                        ->maxValue(720)
                        ->placeholder(fn (Get $get) => self::serviceDuration($get('service_id')))
                        ->helperText('Prazno = trajanje usluge.')
                        ->live(onBlur: true)
                        ->afterStateUpdated(fn (Set $set) => $set('slot', null)),
                    Toggle::make('manual_time')
                        ->tip('Uključi za bilo koje vrijeme, i izvan rasporeda (tada se traži potvrda). Primjer: pacijent može samo u 15:10.')
                        ->label('Ručno vrijeme')
                        ->helperText('Bilo koji početak, i izvan rasporeda.')
                        ->inline(false)
                        ->live(),
                    TimeSelect::make('time')
                        ->tip('Početak termina, 24-satno: odaberi s popisa ili upiši, npr. 15:1. Primjer: 15:10.')
                        ->label('Početak')
                        ->required()
                        ->visible(fn (Get $get) => (bool) $get('manual_time'))
                        ->live(),
                ]),
                ToggleButtons::make('slot')
                    ->tip('Slobodni počeci prema rasporedu i zauzetosti. Primjer: klik na 09:30.')
                    ->label('Slobodni termini')
                    ->options(fn (Get $get) => self::slotOptions($get))
                    ->inline()
                    ->required(fn (Get $get) => ! $get('manual_time'))
                    ->visible(fn (Get $get) => ! $get('manual_time') && self::slotOptions($get) !== []),
                Callout::make('Nema slobodnih termina')
                    ->warning()
                    ->description('Za odabrani dan nema slobodnih termina (ili je dosegnut dnevni limit usluge). Odaberi drugi dan ili uključi "Ručno vrijeme".')
                    ->visible(fn (Get $get) => ! $get('manual_time') && self::isComplete($get) && self::slotOptions($get) === []),
                Callout::make('Izvan rasporeda')
                    ->warning()
                    ->description('Odabrano vrijeme je izvan radnog vremena djelatnika, preklapa se s drugim terminom ili je dosegnut dnevni limit usluge.')
                    ->visible(fn (Get $get) => self::needsForce($get)),
                Checkbox::make('force')
                    ->tip('Potvrda da termin namjerno ide izvan rasporeda ili preko drugog termina; termin se označi kao izvan pravila.')
                    ->label('Svjesno unosim izvan rasporeda')
                    ->accepted()
                    ->visible(fn (Get $get) => self::needsForce($get)),
                ToggleButtons::make('source')
                    ->tip('Kako se pacijent naručio. Primjer: Telefon.')
                    ->label('Izvor')
                    ->options([
                        AppointmentSource::Phone->value => AppointmentSource::Phone->getLabel(),
                        AppointmentSource::InPerson->value => AppointmentSource::InPerson->getLabel(),
                    ])
                    ->default(AppointmentSource::Phone->value)
                    ->inline()
                    ->required(),
            ]),
            // Never required here, even when required in the public form (user request 14.12.2026.).
            Section::make('Dodatna polja')
                ->description('Neobavezno kod ručnog unosa, i kad su u javnoj formi obavezna.')
                ->schema(fn (Get $get) => self::bookingFieldComponents($get('service_id')))
                ->visible(fn (Get $get) => self::bookingFieldComponents($get('service_id')) !== [])
                ->collapsible(),
            Section::make('Ostalo')->schema([
                Tags::input(Tag::TYPE_APPOINTMENT),
                Toggle::make('notify_patient')
                    ->tip('Pacijent dobiva mail s potvrdom i linkom za otkazivanje. Primjer: isključi ako je termin dogovoren uživo i ne treba mail.')
                    ->label('Pošalji potvrdu pacijentu')
                    ->helperText(fn (Get $get) => self::patientHasEmail($get('patient_id')) ? null : 'Pacijent nema email.')
                    ->disabled(fn (Get $get) => ! self::patientHasEmail($get('patient_id'))),
            ]),
            Hidden::make('followup_of_id'),
        ];
    }

    /**
     * Creates the appointment. A slot taken in the meantime (or a manual
     * time outside the schedule without the checkbox) stops the form with
     * a notification instead of saving.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws Halt
     */
    public static function save(array $data, ?User $by): Appointment
    {
        $manual = (bool) ($data['manual_time'] ?? false);

        // A day without free slots hides the slot buttons, and Filament does
        // not validate hidden fields: the slot is then missing.
        if (! $manual && blank($data['slot'] ?? null)) {
            Notification::make()
                ->danger()
                ->title('Odaberi slobodni termin')
                ->body('Za odabrani dan nema slobodnih termina. Odaberi drugi dan ili uključi "Ručno vrijeme".')
                ->send();

            throw new Halt;
        }

        $time = $manual ? substr((string) $data['time'], 0, 5) : (string) $data['slot'];
        $start = LocalDateTime::combine($data['date'], $time);

        try {
            $created = app(CreateAppointment::class)(
                patient: Patient::query()->findOrFail($data['patient_id']),
                service: Service::query()->findOrFail($data['service_id']),
                location: Location::query()->findOrFail($data['location_id']),
                start: $start,
                source: AppointmentSource::from($data['source']),
                user: User::query()->findOrFail($data['user_id']),
                createdBy: $by,
                force: $manual && (bool) ($data['force'] ?? false),
                answers: $data['answers'] ?? [],
                followupOf: filled($data['followup_of_id'] ?? null) ? Appointment::query()->find($data['followup_of_id']) : null,
                notifyPatient: (bool) ($data['notify_patient'] ?? false),
                durationMinutes: self::duration($data['duration'] ?? null),
            );
        } catch (SlotTakenException) {
            Notification::make()
                ->danger()
                ->title($manual ? 'Vrijeme je izvan rasporeda ili zauzeto' : 'Termin je u međuvremenu zauzet')
                ->body($manual ? 'Označi "Svjesno unosim izvan rasporeda" ako ga ipak želiš upisati.' : 'Odaberi drugi slobodni termin.')
                ->send();

            throw new Halt;
        }

        if (filled($data['tags'] ?? null)) {
            $created->appointment->syncTagsWithType($data['tags'], Tag::TYPE_APPOINTMENT);
        }

        return $created->appointment;
    }

    /**
     * Prefill from the calendar ("click on an empty spot"), the patient page
     * or "Zakaži kontrolu".
     *
     * @return array<string, mixed>
     */
    public static function prefill(?int $patientId = null, ?int $followupOfId = null, ?CarbonImmutable $start = null, ?int $userId = null, ?int $locationId = null): array
    {
        $data = ['source' => AppointmentSource::Phone->value];

        if ($followupOfId && $previous = Appointment::query()->with('service')->find($followupOfId)) {
            $days = $previous->service->followup_after_days;

            $data += [
                'patient_id' => $previous->patient_id,
                'location_id' => $previous->location_id,
                'service_id' => $previous->service_id,
                'user_id' => $previous->user_id,
                'followup_of_id' => $previous->id,
                'date' => $days
                    ? $previous->starts_at->setTimezone(config('booking.timezone'))->addDays($days)->toDateString()
                    : null,
            ];
        }

        if ($patientId) {
            $data['patient_id'] = $patientId;
        }

        if ($userId) {
            $data['user_id'] = $userId;
        }

        if ($locationId) {
            $data['location_id'] = $locationId;
        }

        if ($start) {
            $local = $start->setTimezone(config('booking.timezone'));
            $data['date'] = $local->toDateString();
            $data['manual_time'] = true;
            $data['time'] = $local->format('H:i');
        }

        $data['date'] ??= CarbonImmutable::now(config('booking.timezone'))->toDateString();
        $data['notify_patient'] = self::patientHasEmail($data['patient_id'] ?? null);

        return $data;
    }

    private static function patientSelect(): Select
    {
        return Select::make('patient_id')
            ->tip('Upiši barem 3 slova imena ili prezimena, telefon, email ili datum rođenja. Novog pacijenta dodaj gumbom +. Primjer: horv mar.')
            ->label('Pacijent')
            ->required()
            ->searchable()
            ->searchPrompt('Ime i prezime, telefon, email ili datum rođenja')
            ->searchingMessage('Tražim…')
            ->noSearchResultsMessage('Nema takvog pacijenta. Dodaj novog gumbom +.')
            ->searchDebounce(400)
            ->getSearchResultsUsing(fn (string $search) => app(PatientSearch::class)->search($search, 20)
                ->mapWithKeys(fn (Patient $p) => [$p->id => PatientForm::label($p)])
                ->all())
            ->getOptionLabelUsing(fn ($value) => PatientForm::label(Patient::query()->find($value)))
            ->live()
            ->afterStateUpdated(fn (Set $set, $state) => $set('notify_patient', self::patientHasEmail($state)))
            ->createOptionForm(PatientForm::components())
            ->createOptionModalHeading('Novi pacijent')
            ->createOptionUsing(fn (array $data) => Patient::query()->create($data)->getKey());
    }

    /**
     * @return array<int, string>
     */
    private static function serviceOptions(mixed $locationId): array
    {
        if (blank($locationId)) {
            return [];
        }

        return Service::query()->active()
            ->whereHas('locations', fn (Builder $q) => $q->whereKey($locationId))
            ->orderBy('sort')
            ->pluck('name', 'id')
            ->all();
    }

    /**
     * @return array<int, string>
     */
    private static function userOptions(mixed $serviceId): array
    {
        if (blank($serviceId)) {
            return [];
        }

        return User::query()
            ->where('is_active', true)
            ->whereHas('services', fn (Builder $q) => $q->whereKey($serviceId))
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();
    }

    private static function isComplete(Get $get): bool
    {
        return filled($get('location_id')) && filled($get('service_id')) && filled($get('user_id')) && filled($get('date'));
    }

    /**
     * Free starts for the chosen user on the chosen day ("H:i" => "H:i").
     *
     * @return array<string, string>
     */
    private static function slotOptions(Get $get): array
    {
        if (! self::isComplete($get)) {
            return [];
        }

        return self::slotsFor((int) $get('location_id'), (int) $get('service_id'), (int) $get('user_id'), LocalDateTime::date((string) $get('date')), self::duration($get('duration')));
    }

    /** Length typed in the form; null (empty or out of range) = the service's. */
    private static function duration(mixed $value): ?int
    {
        return filled($value) && is_numeric($value) && (int) $value >= 5 && (int) $value <= 720 ? (int) $value : null;
    }

    private static function serviceDuration(mixed $serviceId): ?string
    {
        $minutes = filled($serviceId) ? Service::query()->find($serviceId)?->duration_minutes : null;

        return $minutes ? (string) $minutes : null;
    }

    /**
     * @return array<string, string>
     */
    private static function slotsFor(int $locationId, int $serviceId, int $userId, string $date, ?int $duration): array
    {
        return once(function () use ($locationId, $serviceId, $userId, $date, $duration) {
            $location = Location::query()->find($locationId);
            $service = Service::query()->find($serviceId);
            $user = User::query()->find($userId);

            if (! $location || ! $service || ! $user) {
                return [];
            }

            return app(AvailabilityService::class)
                ->slots($service, $location, $date, $date, $user, public: false, durationMinutes: $duration)
                ->mapWithKeys(function (Slot $slot) {
                    $time = $slot->start->setTimezone(config('booking.timezone'))->format('H:i');

                    return [$time => $time];
                })
                ->all();
        });
    }

    /**
     * Manual time that is not free for the user → warning + checkbox.
     */
    private static function needsForce(Get $get): bool
    {
        if (! $get('manual_time') || blank($get('time')) || ! self::isComplete($get)) {
            return false;
        }

        $start = LocalDateTime::combine((string) $get('date'), (string) $get('time'));

        return ! self::isFree((int) $get('location_id'), (int) $get('service_id'), (int) $get('user_id'), $start->getTimestamp(), self::duration($get('duration')));
    }

    private static function isFree(int $locationId, int $serviceId, int $userId, int $timestamp, ?int $duration): bool
    {
        return once(function () use ($locationId, $serviceId, $userId, $timestamp, $duration) {
            $location = Location::query()->find($locationId);
            $service = Service::query()->find($serviceId);
            $user = User::query()->find($userId);

            return $location && $service && $user && app(AvailabilityService::class)->isSlotFree(
                $user,
                $location,
                $service,
                CarbonImmutable::createFromTimestamp($timestamp),
                enforcePolicy: false,
                durationMinutes: $duration,
            );
        });
    }

    private static function patientHasEmail(mixed $patientId): bool
    {
        return filled($patientId) && filled(Patient::query()->find($patientId)?->email);
    }

    /**
     * Extra questions of the service; optional for staff.
     *
     * @return list<Component|Field>
     */
    private static function bookingFieldComponents(mixed $serviceId): array
    {
        $service = filled($serviceId) ? Service::query()->find($serviceId) : null;

        if (! $service) {
            return [];
        }

        return BookingField::query()->forService($service)->get()
            ->map(function (BookingField $field) {
                $name = 'answers.'.$field->id;
                $options = array_combine($field->options ?? [], $field->options ?? []);

                $component = match ($field->type) {
                    FieldType::Checkbox => Checkbox::make($name),
                    FieldType::Text => TextInput::make($name)->maxLength(500),
                    FieldType::Textarea => Textarea::make($name)->maxLength(2000),
                    FieldType::Select => Select::make($name)->options($options),
                    FieldType::Radio => Radio::make($name)->options($options),
                    FieldType::Date => DatePicker::make($name),
                };

                return $component->label($field->label)->helperText($field->help_text);
            })
            ->values()
            ->all();
    }
}
