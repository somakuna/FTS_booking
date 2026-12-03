<div class="space-y-6">
    @php($btn = 'inline-flex items-center justify-center rounded-lg px-4 py-2 text-sm font-medium focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 focus-visible:ring-offset-2 dark:focus-visible:ring-offset-slate-950')
    @php($card = 'rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-800 dark:bg-slate-900')
    @php($input = 'mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm shadow-sm focus:border-emerald-600 focus:outline-none focus:ring-1 focus:ring-emerald-600 dark:border-slate-700 dark:bg-slate-950')

    @if (! $this->isOpen())
        <div class="{{ $card }}">
            <h1 class="text-xl font-semibold">{{ __('booking.closed') }}</h1>
            @if ($message = $this->closedMessage())
                <p class="mt-2 whitespace-pre-line text-slate-600 dark:text-slate-300">{{ $message }}</p>
            @endif
            @if ($phone = $this->clinic()->phone)
                <p class="mt-2 text-slate-600 dark:text-slate-300">{{ __('booking.call_us', ['phone' => $phone]) }}</p>
            @endif
        </div>
    @else
        {{-- Steps: finished ones show the choice and take you back there. --}}
        @if ($step < 6)
            @php($summary = $this->stepSummary())
            {{-- Phone: "Korak 3 od 5" + progress bar + the choices so far as tappable rows. --}}
            <nav aria-label="Koraci" class="space-y-3 sm:hidden">
                <div>
                    <p class="flex items-baseline justify-between text-sm">
                        <span class="text-slate-500">{{ __('booking.step_of', ['step' => $step, 'total' => 5]) }}</span>
                        <span class="font-semibold text-emerald-800">{{ __('booking.steps')[$step] }}</span>
                    </p>
                    <div class="mt-1.5 grid grid-cols-5 gap-1" aria-hidden="true">
                        @for ($i = 1; $i <= 5; $i++)
                            <span class="h-1.5 rounded-full {{ $i <= $step ? 'bg-emerald-600' : 'bg-slate-200' }}"></span>
                        @endfor
                    </div>
                </div>

                @if ($step > 1)
                    <ul class="divide-y divide-slate-100 overflow-hidden rounded-xl border border-slate-200 bg-white text-sm shadow-sm">
                        @foreach (__('booking.steps') as $number => $label)
                            @continue($number >= $step || ! $summary[$number])
                            <li>
                                <button type="button" wire:click="goToStep({{ $number }})" title="{{ __('booking.change_step', ['step' => $label]) }}"
                                        class="flex w-full items-center gap-3 px-3 py-2 text-left active:bg-emerald-50">
                                    <span class="w-16 shrink-0 text-xs text-slate-500">{{ $label }}</span>
                                    <span class="min-w-0 flex-1 truncate font-medium">{{ $summary[$number] }}</span>
                                    <span class="shrink-0 text-xs text-emerald-700">{{ __('booking.change') }}</span>
                                </button>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </nav>

            <nav aria-label="Koraci" class="hidden sm:block">
                <ol class="flex flex-wrap items-center gap-x-1.5 gap-y-2">
                    @foreach (__('booking.steps') as $number => $label)
                        @continue($number === 6)
                        <li class="flex items-center gap-1.5">
                            @if ($number > 1)
                                <span class="hidden h-px w-5 bg-slate-300 sm:block" aria-hidden="true"></span>
                            @endif

                            @if ($number < $step)
                                <button type="button" wire:click="goToStep({{ $number }})" title="{{ __('booking.change_step', ['step' => $label]) }}"
                                        class="inline-flex items-center gap-2 rounded-full border border-emerald-200 bg-emerald-50 py-1 pl-1 pr-3 text-left text-sm text-emerald-950 transition hover:border-emerald-500 hover:bg-emerald-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500">
                                    <span class="flex size-6 shrink-0 items-center justify-center rounded-full bg-emerald-700 text-white" aria-hidden="true">
                                        <svg class="size-3.5" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M16.7 5.3a1 1 0 0 1 0 1.4l-8 8a1 1 0 0 1-1.4 0l-4-4a1 1 0 1 1 1.4-1.4L8 12.6l7.3-7.3a1 1 0 0 1 1.4 0Z" clip-rule="evenodd"/></svg>
                                    </span>
                                    <span class="flex flex-col leading-tight">
                                        <span class="text-xs text-emerald-700">{{ $label }}</span>
                                        @if ($summary[$number])
                                            <span class="font-medium">{{ $summary[$number] }}</span>
                                        @endif
                                    </span>
                                </button>
                            @elseif ($number === $step)
                                <span aria-current="step" class="inline-flex items-center gap-2 rounded-full bg-emerald-700 py-1 pl-1 pr-3 text-sm font-medium text-white shadow-sm">
                                    <span class="flex size-6 shrink-0 items-center justify-center rounded-full bg-white text-emerald-800">{{ $number }}</span>
                                    {{ $label }}
                                </span>
                            @else
                                <span class="inline-flex items-center gap-2 py-1 pr-1 text-sm text-slate-400">
                                    <span class="flex size-6 shrink-0 items-center justify-center rounded-full border border-slate-300">{{ $number }}</span>
                                    <span class="hidden sm:inline">{{ $label }}</span>
                                </span>
                            @endif
                        </li>
                    @endforeach
                </ol>
            </nav>
        @endif

        @if ($step > 1 && $step < 6)
            <button type="button" wire:click="back" class="text-sm text-emerald-700 hover:underline dark:text-emerald-300">← {{ __('booking.back') }}</button>
        @endif

        @if ($notice)
            <div role="alert" class="rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-700 dark:bg-amber-950 dark:text-amber-200">{{ $notice }}</div>
        @endif

        {{-- 1. Location --}}
        @if ($step === 1)
            <h1 class="text-2xl font-semibold">{{ __('booking.location.heading') }}</h1>
            <div class="grid gap-3 sm:grid-cols-2">
                @forelse ($this->locations as $location)
                    @if ($this->locationOpen($location))
                        <button type="button" wire:click="chooseLocation({{ $location->id }})" class="{{ $card }} text-left transition hover:border-emerald-500 focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500">
                            <span class="block font-semibold">{{ $location->name }}</span>
                            @if ($location->address)
                                <span class="mt-1 block text-sm text-slate-600 dark:text-slate-300">{{ $location->address }}</span>
                            @endif
                        </button>
                    @else
                        <div class="{{ $card }} opacity-70" aria-disabled="true">
                            <span class="block font-semibold">{{ $location->name }}</span>
                            <span class="mt-1 block text-sm text-slate-600 dark:text-slate-300">{{ $location->online_booking_message ?: __('booking.location.unavailable') }}</span>
                        </div>
                    @endif
                @empty
                    <p class="text-slate-600 dark:text-slate-300">{{ __('booking.location.none') }}</p>
                @endforelse
            </div>
        @endif

        {{-- 2. Service --}}
        @if ($step === 2)
            <h1 class="text-2xl font-semibold">{{ __('booking.service.heading') }}</h1>
            <p class="text-sm text-slate-600 dark:text-slate-300">{{ $this->location?->name }}</p>
            <div class="grid gap-3">
                @forelse ($this->services as $service)
                    <button type="button" wire:click="chooseService({{ $service->id }})" class="{{ $card }} text-left transition hover:border-emerald-500 focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500">
                        <span class="flex items-baseline justify-between gap-4">
                            <span class="font-semibold">{{ $service->name }}</span>
                            <span class="shrink-0 text-sm text-slate-500">{{ __('booking.service.duration', ['minutes' => $service->duration_minutes]) }}</span>
                        </span>
                        @if ($service->description)
                            <span class="mt-1 block whitespace-pre-line text-sm text-slate-600 dark:text-slate-300">{{ $service->description }}</span>
                        @endif
                    </button>
                @empty
                    <p class="text-slate-600 dark:text-slate-300">{{ __('booking.service.none') }}</p>
                @endforelse
            </div>
        @endif

        {{-- 3. Date --}}
        @if ($step === 3)
            <h1 class="text-2xl font-semibold">{{ __('booking.date.heading') }}</h1>
            <p class="text-sm text-slate-600 dark:text-slate-300">{{ $this->service?->name }} · {{ $this->location?->name }}</p>
            <div class="{{ $card }}">
                <div class="mb-3 flex items-center justify-between">
                    <button type="button" wire:click="previousMonth" @disabled(! $this->canGoBack()) class="{{ $btn }} text-slate-700 hover:bg-slate-100 disabled:opacity-30 dark:text-slate-200 dark:hover:bg-slate-800" aria-label="{{ __('booking.date.prev') }}">←</button>
                    <span class="font-semibold">{{ $this->monthTitle() }}</span>
                    <button type="button" wire:click="nextMonth" @disabled(! $this->canGoForward()) class="{{ $btn }} text-slate-700 hover:bg-slate-100 disabled:opacity-30 dark:text-slate-200 dark:hover:bg-slate-800" aria-label="{{ __('booking.date.next') }}">→</button>
                </div>
                <table class="w-full table-fixed text-center text-sm" wire:loading.class="opacity-50">
                    <thead>
                        <tr>
                            @foreach (__('booking.date.weekdays') as $weekday)
                                <th class="pb-2 font-medium text-slate-500">{{ $weekday }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($this->weeks() as $week)
                            <tr>
                                @foreach ($week as $day)
                                    <td class="p-0.5">
                                        @if ($day['inMonth'] && $day['available'])
                                            <button type="button" wire:click="chooseDate('{{ $day['date'] }}')" class="w-full rounded-lg bg-emerald-50 py-2 font-semibold text-emerald-800 hover:bg-emerald-600 hover:text-white focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 dark:bg-emerald-950 dark:text-emerald-200" aria-label="{{ \Carbon\CarbonImmutable::parse($day['date'])->format('d.m.Y.') }}">{{ $day['day'] }}</button>
                                        @elseif ($day['inMonth'])
                                            <span class="block py-2 text-slate-300 dark:text-slate-700">{{ $day['day'] }}</span>
                                        @endif
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                @if ($this->availableDays === [])
                    <p class="mt-3 text-sm text-slate-600 dark:text-slate-300">{{ __('booking.date.none') }}</p>
                @endif
            </div>
        @endif

        {{-- 4. Time --}}
        @if ($step === 4)
            <h1 class="text-2xl font-semibold">{{ __('booking.time.heading') }}</h1>
            <p class="text-sm text-slate-600 dark:text-slate-300">{{ $this->dayTitle() }} · {{ $this->service?->name }} · {{ $this->location?->name }}</p>
            <div class="grid grid-cols-3 gap-2 sm:grid-cols-5">
                @forelse ($this->times as $time)
                    <button type="button" wire:click="chooseTime('{{ $time }}')" class="{{ $btn }} border border-emerald-200 bg-white text-emerald-800 hover:bg-emerald-600 hover:text-white dark:border-emerald-900 dark:bg-slate-900 dark:text-emerald-200">{{ $time }}</button>
                @empty
                    <p class="col-span-full text-slate-600 dark:text-slate-300">{{ __('booking.time.none') }}</p>
                @endforelse
            </div>
        @endif

        {{-- 5. Details --}}
        @if ($step === 5)
            <h1 class="text-2xl font-semibold">{{ __('booking.details.heading') }}</h1>
            {{-- On phones the step list above already shows these choices. --}}
            <p class="hidden rounded-lg bg-emerald-50 p-3 text-sm text-emerald-900 sm:block dark:bg-emerald-950 dark:text-emerald-100">
                {{ __('booking.details.summary', ['service' => $this->service?->name, 'location' => $this->location?->name, 'date' => $this->dateLabel(), 'time' => $time]) }}
            </p>

            <form wire:submit="submit" class="{{ $card }} space-y-4" novalidate>
                @error('form') <p role="alert" class="text-sm text-red-600">{{ $message }}</p> @enderror

                <div class="grid gap-4 sm:grid-cols-2">
                    @foreach (['first_name' => 'given-name', 'last_name' => 'family-name'] as $name => $autocomplete)
                        <label class="block text-sm font-medium">{{ __("booking.details.{$name}") }}
                            <input type="text" wire:model="person.{{ $name }}" autocomplete="{{ $autocomplete }}" class="{{ $input }}" required>
                            @error("person.{$name}") <span class="mt-1 block text-xs text-red-600">{{ $message }}</span> @enderror
                        </label>
                    @endforeach

                    <label class="block text-sm font-medium">{{ __('booking.details.email') }}
                        <input type="email" wire:model="person.email" autocomplete="email" class="{{ $input }}" required>
                        <span class="mt-1 block text-xs font-normal text-slate-500">{{ __('booking.details.email_help') }}</span>
                        @error('person.email') <span class="mt-1 block text-xs text-red-600">{{ $message }}</span> @enderror
                    </label>

                    <label class="block text-sm font-medium">{{ __('booking.details.phone') }}
                        <input type="tel" wire:model="person.phone" autocomplete="tel" class="{{ $input }}" required>
                        <span class="mt-1 block text-xs font-normal text-slate-500">{{ __('booking.details.phone_help') }}</span>
                        @error('person.phone') <span class="mt-1 block text-xs text-red-600">{{ $message }}</span> @enderror
                    </label>

                    <label class="block text-sm font-medium">{{ __('booking.details.date_of_birth') }}
                        {{-- Browser's own date picker (like the extra date fields): calendar on desktop, wheel on phones; value is Y-m-d. --}}
                        <input type="date" wire:model="person.date_of_birth" min="1900-01-01" max="{{ now(config('booking.timezone'))->toDateString() }}" autocomplete="bday" class="{{ $input }}" required>
                        @error('person.date_of_birth') <span class="mt-1 block text-xs text-red-600">{{ $message }}</span> @enderror
                    </label>
                </div>

                @foreach ($this->fields as $field)
                    @php($name = "answers.{$field->id}")
                    <div class="text-sm">
                        @switch($field->type)
                            @case(\App\Enums\FieldType::Checkbox)
                                <label class="flex items-start gap-2">
                                    <input type="checkbox" wire:model="{{ $name }}" class="mt-0.5 rounded border-slate-300 text-emerald-600">
                                    <span>{{ $field->label }}@if ($field->is_required) *@endif</span>
                                </label>
                                @break
                            @case(\App\Enums\FieldType::Textarea)
                                <label class="block font-medium">{{ $field->label }}@if ($field->is_required) *@endif
                                    <textarea wire:model="{{ $name }}" rows="3" class="{{ $input }}"></textarea>
                                </label>
                                @break
                            @case(\App\Enums\FieldType::Select)
                                <label class="block font-medium">{{ $field->label }}@if ($field->is_required) *@endif
                                    <select wire:model="{{ $name }}" class="{{ $input }}">
                                        <option value="">—</option>
                                        @foreach ($field->options ?? [] as $option)
                                            <option value="{{ $option }}">{{ $option }}</option>
                                        @endforeach
                                    </select>
                                </label>
                                @break
                            @case(\App\Enums\FieldType::Radio)
                                <fieldset>
                                    <legend class="font-medium">{{ $field->label }}@if ($field->is_required) *@endif</legend>
                                    <div class="mt-1 flex flex-wrap gap-4">
                                        @foreach ($field->options ?? [] as $option)
                                            <label class="flex items-center gap-2"><input type="radio" wire:model="{{ $name }}" value="{{ $option }}" class="text-emerald-600"> {{ $option }}</label>
                                        @endforeach
                                    </div>
                                </fieldset>
                                @break
                            @case(\App\Enums\FieldType::Date)
                                <label class="block font-medium">{{ $field->label }}@if ($field->is_required) *@endif
                                    <input type="date" wire:model="{{ $name }}" class="{{ $input }}">
                                </label>
                                @break
                            @default
                                <label class="block font-medium">{{ $field->label }}@if ($field->is_required) *@endif
                                    <input type="text" wire:model="{{ $name }}" class="{{ $input }}">
                                </label>
                        @endswitch
                        @if ($field->help_text)
                            <span class="mt-1 block text-xs text-slate-500">{{ $field->help_text }}</span>
                        @endif
                        @error($name) <span class="mt-1 block text-xs text-red-600">{{ $message }}</span> @enderror
                    </div>
                @endforeach

                {{-- Honeypot: hidden from people and screen readers. --}}
                <div class="hidden" aria-hidden="true">
                    <label>Web stranica <input type="text" wire:model="website" tabindex="-1" autocomplete="off"></label>
                </div>

                <label class="flex items-start gap-2 text-sm">
                    <input type="checkbox" wire:model="consent" class="mt-0.5 rounded border-slate-300 text-emerald-600" required>
                    <span>
                        {{ __('booking.details.consent') }}
                        @if ($privacy = $this->clinic()->privacy_policy_url)
                            <a href="{{ $privacy }}" target="_blank" rel="noopener" class="text-emerald-700 underline dark:text-emerald-300">{{ __('booking.details.privacy_policy') }}</a>
                        @endif
                    </span>
                </label>
                @error('consent') <span class="block text-xs text-red-600">{{ $message }}</span> @enderror

                @if ($this->turnstileEnabled())
                    <div wire:ignore data-sitekey="{{ config('services.turnstile.key') }}" x-data x-init="bookingTurnstile($el, $wire)"></div>
                    @error('turnstile') <span class="block text-xs text-red-600">{{ $message }}</span> @enderror
                @endif

                <button type="submit" wire:loading.attr="disabled" class="{{ $btn }} w-full bg-emerald-700 text-white hover:bg-emerald-800 disabled:opacity-60 sm:w-auto">
                    {{ __('booking.details.submit') }}
                </button>
            </form>
        @endif

        {{-- 6. Done --}}
        @if ($step === 6)
            <div class="{{ $card }}">
                <h1 class="text-2xl font-semibold">{{ __('booking.done.heading') }}</h1>
                <p class="mt-2">{{ __('booking.done.text') }}</p>
                <p class="mt-2 text-sm text-slate-600 dark:text-slate-300">{{ __('booking.done.ttl', ['minutes' => $this->ttlMinutes()]) }}</p>
                <button type="button" wire:click="restart" class="{{ $btn }} mt-4 border border-slate-300 hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800">{{ __('booking.done.again') }}</button>
            </div>
        @endif
    @endif
</div>
