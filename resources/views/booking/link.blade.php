@php
    $tz = config('booking.timezone');
    $card = 'rounded-xl border border-slate-200 bg-white p-6 shadow-sm dark:border-slate-800 dark:bg-slate-900';
    $btn = 'inline-flex items-center justify-center rounded-lg px-4 py-2 text-sm font-medium focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500';
    $phone = $appointment?->location?->phone ?: app(\App\Settings\ClinicSettings::class)->phone;
@endphp

<x-layouts::public :title="__('booking.manage.heading')">
    <div class="space-y-4">
        @if (session('booking_status'))
            <div role="status" class="rounded-lg border border-emerald-300 bg-emerald-50 p-3 text-sm text-emerald-900 dark:border-emerald-800 dark:bg-emerald-950 dark:text-emerald-200">{{ session('booking_status') }}</div>
        @endif

        <div class="{{ $card }}">
            @switch($state)
                @case('invalid')
                    <h1 class="text-2xl font-semibold">{{ __('booking.link.invalid') }}</h1>
                    <p class="mt-2 text-slate-600 dark:text-slate-300">{{ __('booking.link.invalid_text') }}</p>
                    @break

                @case('expired')
                    <h1 class="text-2xl font-semibold">{{ __('booking.link.expired') }}</h1>
                    <p class="mt-2 text-slate-600 dark:text-slate-300">{{ __('booking.link.expired_text') }}</p>
                    <a href="{{ route('booking') }}" class="{{ $btn }} mt-4 bg-emerald-700 text-white hover:bg-emerald-800">{{ __('booking.link.book_again') }}</a>
                    @break

                @case('already-verified')
                    <h1 class="text-2xl font-semibold">{{ __('booking.link.already_verified') }}</h1>
                    <p class="mt-2 text-slate-600 dark:text-slate-300">{{ __('booking.link.already_verified_text') }}</p>
                    @break

                @case('past')
                    <h1 class="text-2xl font-semibold">{{ __('booking.link.past') }}</h1>
                    <a href="{{ route('booking') }}" class="{{ $btn }} mt-4 bg-emerald-700 text-white hover:bg-emerald-800">{{ __('booking.link.book_again') }}</a>
                    @break

                @default
                    <h1 class="text-2xl font-semibold">{{ $state === 'verify' ? __('booking.link.verify') : __('booking.manage.heading') }}</h1>

                    @php($start = $appointment->starts_at->setTimezone($tz))
                    <dl class="mt-4 grid gap-x-6 gap-y-2 text-sm sm:grid-cols-[auto_1fr]">
                        <dt class="text-slate-500">Datum</dt>
                        <dd class="font-medium">{{ \App\Support\CroatianDate::dayAndDate($start) }}</dd>
                        <dt class="text-slate-500">Vrijeme</dt>
                        <dd class="font-medium">{{ $start->format('H:i') }}–{{ $appointment->ends_at->setTimezone($tz)->format('H:i') }}</dd>
                        <dt class="text-slate-500">Usluga</dt>
                        <dd>{{ $appointment->service?->name }}</dd>
                        <dt class="text-slate-500">Lokacija</dt>
                        <dd>
                            {{ $appointment->location?->name }}
                            @if ($appointment->location?->address)<br><span class="text-slate-600 dark:text-slate-300">{{ $appointment->location->address }}</span>@endif
                            @if ($appointment->location?->map_url)<br><a href="{{ $appointment->location->map_url }}" target="_blank" rel="noopener noreferrer" class="text-emerald-700 underline dark:text-emerald-300">{{ __('booking.manage.map') }}</a>@endif
                        </dd>
                        @if ($state === 'manage')
                            <dt class="text-slate-500">{{ __('booking.manage.status') }}</dt>
                            <dd>{{ $appointment->status->getLabel() }}</dd>
                        @endif
                    </dl>

                    @if ($appointment->location?->arrival_instructions)
                        <h2 class="mt-4 text-sm font-semibold">{{ __('booking.manage.arrival') }}</h2>
                        <p class="whitespace-pre-line text-sm text-slate-600 dark:text-slate-300">{{ $appointment->location->arrival_instructions }}</p>
                    @endif
                    @if ($appointment->location?->what_to_bring)
                        <h2 class="mt-4 text-sm font-semibold">{{ __('booking.manage.bring') }}</h2>
                        <p class="whitespace-pre-line text-sm text-slate-600 dark:text-slate-300">{{ $appointment->location->what_to_bring }}</p>
                    @endif

                    @if ($state === 'verify')
                        <form method="POST" action="{{ route('appointment.verify', $token) }}" class="mt-6">
                            @csrf
                            <button type="submit" class="{{ $btn }} bg-emerald-700 text-white hover:bg-emerald-800">{{ __('booking.link.verify_button') }}</button>
                        </form>
                    @else
                        {{-- Attendance must be confirmed (user request 11.12.2026.): hard to miss. --}}
                        @php($notice = 'mt-6 rounded-lg border border-amber-300 bg-amber-50 p-4 text-sm text-amber-950 dark:border-amber-700 dark:bg-amber-950 dark:text-amber-100')
                        @if ($confirmOpensAt)
                            <div role="note" class="{{ $notice }}">
                                <p class="font-semibold">{{ __('booking.manage.confirm_needed') }}</p>
                                <p class="mt-1">{{ __('booking.manage.confirm_not_yet', ['date' => $confirmOpensAt]) }}</p>
                            </div>
                        @elseif ($canConfirm && $appointment->status === \App\Enums\AppointmentStatus::Booked)
                            <div role="note" class="{{ $notice }}">
                                <p class="font-semibold">{{ __('booking.manage.confirm_needed') }}</p>
                                <p class="mt-1">{{ __('booking.manage.confirm_now') }}</p>
                            </div>
                        @endif
                        <div class="mt-6 flex flex-wrap gap-3">
                            @if ($canConfirm)
                                <form method="POST" action="{{ route('appointment.confirm', $token) }}">
                                    @csrf
                                    <button type="submit" class="{{ $btn }} bg-emerald-700 text-white hover:bg-emerald-800">{{ __('booking.manage.confirm_button') }}</button>
                                </form>
                            @endif
                            @if ($canAddToCalendar)
                                <a href="{{ route('appointment.calendar', $token) }}" class="{{ $btn }} border border-slate-300 text-slate-800 hover:bg-slate-50 dark:border-slate-600 dark:text-slate-100 dark:hover:bg-slate-800">{{ __('booking.manage.calendar_button') }}</a>
                            @endif
                            @if ($canCancel)
                                <form method="POST" action="{{ route('appointment.cancel', $token) }}" onsubmit="return confirm(@js(__('booking.manage.cancel_confirm')))">
                                    @csrf
                                    <button type="submit" class="{{ $btn }} border border-red-300 text-red-700 hover:bg-red-50 dark:border-red-800 dark:text-red-300 dark:hover:bg-red-950">{{ __('booking.manage.cancel_button') }}</button>
                                </form>
                            @endif
                        </div>
                        @if ($cancelLocked)
                            <p class="mt-4 text-sm text-slate-600 dark:text-slate-300">{{ __('booking.manage.cancel_locked', ['phone' => $phone]) }}</p>
                        @endif
                    @endif
            @endswitch
        </div>
    </div>
</x-layouts::public>
