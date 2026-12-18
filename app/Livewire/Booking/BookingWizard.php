<?php

namespace App\Livewire\Booking;

use App\Actions\Appointments\BookOnline;
use App\Enums\FieldType;
use App\Exceptions\SlotTakenException;
use App\Exceptions\TooManyPendingBookings;
use App\Models\BookingField;
use App\Models\Location;
use App\Models\Patient;
use App\Models\Service;
use App\Services\Availability\AvailabilityService;
use App\Services\Availability\BookingPolicy;
use App\Services\Availability\OnlineBookingGate;
use App\Services\Availability\Slot;
use App\Services\Patients\PhoneNormalizer;
use App\Settings\BookingSettings;
use App\Settings\ClinicSettings;
use App\Support\CroatianDate;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use RyanChandler\LaravelCloudflareTurnstile\Rules\Turnstile;

/**
 * Public booking (docs/05-javni-booking.md): location → service → date →
 * time → details → "check your email". Every choice is re-checked on the
 * server; the slot is checked once more by CreateAppointment.
 */
#[Layout('layouts::public')]
#[Title('Naručivanje')]
class BookingWizard extends Component
{
    /** Bookings per IP per hour. */
    public const RATE_LIMIT = 5;

    public int $step = 1;

    public ?int $locationId = null;

    public ?int $serviceId = null;

    /** "Y-m" shown in the calendar. */
    public string $month = '';

    public ?string $date = null;

    public ?string $time = null;

    /** @var array{first_name: string, last_name: string, email: string, phone: string, date_of_birth: string} */
    public array $person = ['first_name' => '', 'last_name' => '', 'email' => '', 'phone' => '', 'date_of_birth' => ''];

    /** @var array<int|string, mixed> booking field id => answer */
    public array $answers = [];

    public bool $consent = false;

    /** Honeypot: hidden from people, bots fill it in. */
    public string $website = '';

    public string $turnstile = '';

    public ?string $notice = null;

    public function mount(): void
    {
        $this->month = $this->now()->format('Y-m');
    }

    public function render(): View
    {
        return view('livewire.booking.wizard');
    }

    // ---- steps -----------------------------------------------------------

    public function chooseLocation(int $id): void
    {
        $location = $this->locations->firstWhere('id', $id);

        abort_unless($location && $this->gate()->isLocationOpen($location, $this->now()), 404);

        $this->locationId = $id;
        $this->serviceId = $this->date = $this->time = null;
        $this->notice = null;
        $this->step = 2;
    }

    public function chooseService(int $id): void
    {
        abort_unless($this->services->contains('id', $id), 404);

        $this->serviceId = $id;
        $this->date = $this->time = null;
        $this->month = $this->now()->format('Y-m');
        $this->answers = [];
        $this->step = 3;
    }

    public function previousMonth(): void
    {
        $month = CarbonImmutable::createFromFormat('!Y-m', $this->month)->subMonth();

        if ($month->format('Y-m') >= $this->now()->format('Y-m')) {
            $this->month = $month->format('Y-m');
        }
    }

    public function nextMonth(): void
    {
        $month = CarbonImmutable::createFromFormat('!Y-m', $this->month)->addMonth();

        if ($month->format('Y-m') <= $this->lastMonth()) {
            $this->month = $month->format('Y-m');
        }
    }

    public function chooseDate(string $date): void
    {
        abort_unless((bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $date), 404);

        // Checked against the date's own month: a click on a day while the
        // calendar was switching months (fast clicks) must not fail.
        $this->month = substr($date, 0, 7);
        unset($this->availableDays);

        abort_unless(in_array($date, $this->availableDays, true), 404);

        $this->date = $date;
        $this->time = null;
        $this->notice = null;
        $this->step = 4;
    }

    public function chooseTime(string $time): void
    {
        abort_unless(in_array($time, $this->times, true), 404);

        $this->time = $time;
        $this->notice = null;
        $this->step = 5;
    }

    public function back(): void
    {
        $this->notice = null;
        $this->step = max(1, $this->step - 1);
    }

    /**
     * Breadcrumb: back to an earlier step; the choices made there stay
     * selected until something else is chosen. Never forward, never out
     * of the "check your email" step.
     */
    public function goToStep(int $step): void
    {
        if ($step < 1 || $step >= $this->step || $this->step === 6) {
            return;
        }

        $this->notice = null;
        $this->step = $step;
    }

    /**
     * What was chosen in each finished step, for the breadcrumb.
     *
     * @return array<int, ?string>
     */
    public function stepSummary(): array
    {
        return [
            1 => $this->location?->name,
            2 => $this->service?->name,
            3 => $this->date ? CarbonImmutable::createFromFormat('!Y-m-d', $this->date)->format('d.m.Y.') : null,
            4 => $this->time,
            5 => null,
            6 => null,
        ];
    }

    public function restart(): void
    {
        $this->reset();
        $this->mount();
    }

    public function submit(BookOnline $book): void
    {
        abort_unless($this->step === 5 && $this->service && $this->location && $this->date && $this->time, 404);

        $key = 'booking:'.request()->ip();

        if (RateLimiter::tooManyAttempts($key, self::RATE_LIMIT)) {
            $this->addError('form', __('booking.details.too_many'));

            return;
        }

        // A bot filled the hidden field: same answer as for people, nothing saved.
        if ($this->website !== '') {
            $this->step = 6;

            return;
        }

        // Everything else first: a Turnstile token can be verified only once,
        // so it is checked when the rest of the form is valid.
        $this->validate(Arr::except($this->rules(), 'turnstile'));

        if ($this->turnstileEnabled()) {
            try {
                $this->validate(['turnstile' => ['required', new Turnstile]]);
            } catch (ValidationException $e) {
                $this->setErrorBag($e->validator->errors());
                $this->turnstile = '';
                $this->dispatch('turnstile-reset');

                return;
            }
        }

        RateLimiter::hit($key, 3600);

        try {
            $book(
                $this->service,
                $this->location,
                CarbonImmutable::createFromFormat('Y-m-d H:i', "{$this->date} {$this->time}", $this->tz()),
                $this->person,
                $this->answers,
            );
        } catch (SlotTakenException) {
            $this->time = null;
            $this->notice = __('booking.time.taken');
            $this->step = 4;
            unset($this->times, $this->availableDays);

            return;
        } catch (TooManyPendingBookings) {
            // Same answer as a successful booking: the page never tells
            // whether an email address is known.
        }

        $this->step = 6;
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        $rules = [
            'person.first_name' => ['required', 'string', 'max:100'],
            'person.last_name' => ['required', 'string', 'max:100'],
            'person.email' => ['required', 'email:rfc', 'max:255'],
            'person.phone' => ['required', 'string', 'max:50', function (string $attribute, mixed $value, Closure $fail) {
                if (strlen(PhoneNormalizer::normalize((string) $value)) < 8) {
                    $fail(__('booking.validation.phone'));
                }
            }],
            'person.date_of_birth' => ['required', 'string', function (string $attribute, mixed $value, Closure $fail) {
                $date = Patient::parseDate((string) $value);

                if (! $date || $date > $this->now()->toDateString() || $date < $this->now()->subYears(120)->toDateString()) {
                    $fail(__('booking.validation.date_of_birth'));
                }
            }],
            'consent' => ['accepted'],
        ];

        if ($this->turnstileEnabled()) {
            $rules['turnstile'] = ['required', new Turnstile];
        }

        foreach ($this->fields as $field) {
            $rules["answers.{$field->id}"] = self::answerRules($field);
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return [
            'person.first_name' => mb_strtolower(__('booking.details.first_name')),
            'person.last_name' => mb_strtolower(__('booking.details.last_name')),
            'person.email' => 'email',
            'person.phone' => mb_strtolower(__('booking.details.phone')),
            'person.date_of_birth' => mb_strtolower(__('booking.details.date_of_birth')),
            'consent' => 'privola',
            'turnstile' => 'provjera',
            ...$this->fields->mapWithKeys(fn (BookingField $f) => ["answers.{$f->id}" => $f->label])->all(),
        ];
    }

    /**
     * @return list<mixed>
     */
    private static function answerRules(BookingField $field): array
    {
        $required = $field->is_required ? 'required' : 'nullable';

        return match ($field->type) {
            FieldType::Checkbox => $field->is_required ? ['accepted'] : ['nullable', 'boolean'],
            FieldType::Text => [$required, 'string', 'max:500'],
            FieldType::Textarea => [$required, 'string', 'max:2000'],
            FieldType::Select, FieldType::Radio => [$required, Rule::in($field->options ?? [])],
            FieldType::Date => [$required, 'date_format:Y-m-d'],
        };
    }

    // ---- data for the view -------------------------------------------------

    public function isOpen(): bool
    {
        return $this->gate()->isGloballyOpen($this->now());
    }

    public function closedMessage(): ?string
    {
        return $this->gate()->globalMessage();
    }

    /**
     * Active locations that offer at least one service bookable online; closed ones
     * are listed too (with their message).
     *
     * @return Collection<int, Location>
     */
    #[Computed]
    public function locations(): Collection
    {
        return Location::query()->active()
            ->whereHas('services', fn (Builder $q) => $q->bookableOnline())
            ->orderBy('sort')
            ->get();
    }

    public function locationOpen(Location $location): bool
    {
        return $this->gate()->isLocationOpen($location, $this->now());
    }

    /**
     * @return Collection<int, Service>
     */
    #[Computed]
    public function services(): Collection
    {
        if (! $this->locationId) {
            return new Collection;
        }

        return Service::query()->bookableOnline()
            ->whereHas('locations', fn (Builder $q) => $q->whereKey($this->locationId))
            ->orderBy('sort')
            ->get();
    }

    #[Computed]
    public function location(): ?Location
    {
        return $this->locationId ? Location::query()->find($this->locationId) : null;
    }

    #[Computed]
    public function service(): ?Service
    {
        return $this->serviceId ? Service::query()->find($this->serviceId) : null;
    }

    /**
     * @return list<string> "Y-m-d"
     */
    #[Computed]
    public function availableDays(): array
    {
        if (! $this->service || ! $this->location) {
            return [];
        }

        [$year, $month] = array_map('intval', explode('-', $this->month));

        return app(AvailabilityService::class)->availableDays($this->service, $this->location, $year, $month, $this->now());
    }

    /**
     * Calendar grid for $month, weeks from Monday.
     *
     * @return list<list<array{date: string, day: int, inMonth: bool, available: bool}>>
     */
    public function weeks(): array
    {
        $first = CarbonImmutable::createFromFormat('!Y-m', $this->month, $this->tz());
        $cursor = $first->startOfWeek(CarbonImmutable::MONDAY);
        $end = $first->endOfMonth()->endOfWeek(CarbonImmutable::SUNDAY);
        $available = array_flip($this->availableDays);
        $weeks = [];

        while ($cursor->lte($end)) {
            $week = [];

            for ($i = 0; $i < 7; $i++) {
                $date = $cursor->toDateString();
                $week[] = [
                    'date' => $date,
                    'day' => $cursor->day,
                    'inMonth' => $cursor->month === $first->month,
                    'available' => isset($available[$date]),
                ];
                $cursor = $cursor->addDay();
            }

            $weeks[] = $week;
        }

        return $weeks;
    }

    public function monthTitle(): string
    {
        return ucfirst(CarbonImmutable::createFromFormat('!Y-m', $this->month)->locale('hr')->translatedFormat('F Y.'));
    }

    public function canGoBack(): bool
    {
        return $this->month > $this->now()->format('Y-m');
    }

    public function canGoForward(): bool
    {
        return $this->month < $this->lastMonth();
    }

    /**
     * Free starts on the chosen day ("H:i").
     *
     * @return list<string>
     */
    #[Computed]
    public function times(): array
    {
        if (! $this->service || ! $this->location || ! $this->date) {
            return [];
        }

        return app(AvailabilityService::class)
            ->slots($this->service, $this->location, $this->date, $this->date, public: true, now: $this->now())
            ->map(fn (Slot $slot) => $slot->start->setTimezone($this->tz())->format('H:i'))
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @return Collection<int, BookingField>
     */
    #[Computed]
    public function fields(): Collection
    {
        return $this->service ? BookingField::query()->forService($this->service)->get() : new Collection;
    }

    public function dateLabel(): string
    {
        return $this->date ? CarbonImmutable::parse($this->date)->format('d.m.Y.') : '';
    }

    public function dayTitle(): string
    {
        return $this->date ? CroatianDate::dayAndDate(CarbonImmutable::parse($this->date)) : '';
    }

    public function ttlMinutes(): int
    {
        return app(BookingSettings::class)->verification_ttl_minutes;
    }

    public function clinic(): ClinicSettings
    {
        return app(ClinicSettings::class);
    }

    public function turnstileEnabled(): bool
    {
        // Required in production; locally only when keys are configured.
        return app()->isProduction() || filled(config('services.turnstile.secret'));
    }

    private function lastMonth(): string
    {
        $last = $this->service
            ? BookingPolicy::for($this->service)->lastBookableDate($this->now())
            : $this->now()->addDays(app(BookingSettings::class)->max_booking_days)->toDateString();

        return substr($last, 0, 7);
    }

    private function gate(): OnlineBookingGate
    {
        return app(OnlineBookingGate::class);
    }

    private function now(): CarbonImmutable
    {
        return CarbonImmutable::now($this->tz());
    }

    private function tz(): string
    {
        return config('booking.timezone');
    }
}
