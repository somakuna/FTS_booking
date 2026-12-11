{{-- Hover card of a calendar event (user request 11.12.2026.). Rendered on the server, values escaped;
     shown by x-tooltip in AppointmentsCalendar::eventContent(). Badges in the same colours as the lists. --}}
@php
    /** @var \App\Models\Appointment $appointment */
    $tz = config('booking.timezone');
    $start = $appointment->starts_at->setTimezone($tz);
    $patient = $appointment->patient;
    $known = $patient && ! $patient->isAnonymized();
    $staffColor = \App\Support\HexColor::isValid($appointment->user?->color)
        ? \Filament\Support\Colors\Color::hex($appointment->user->color)
        : 'gray';
@endphp
<div class="fts-event-card space-y-2 p-1 text-start text-xs leading-snug">
    <div class="text-sm font-semibold">
        {{ \App\Support\CroatianDate::dayAndDate($start) }}, {{ $start->format('H:i') }}–{{ $appointment->ends_at->setTimezone($tz)->format('H:i') }}
    </div>

    <div class="flex flex-wrap gap-1">
        <x-filament::badge size="sm" :color="$appointment->status->getColor()">{{ $appointment->status->getLabel() }}</x-filament::badge>
        @if ($appointment->outside_policy)
            <x-filament::badge size="sm" color="warning">Izvan rasporeda</x-filament::badge>
        @endif
        @if ($appointment->followup_of_id)
            <x-filament::badge size="sm" color="info">Kontrola</x-filament::badge>
        @endif
        @foreach ($appointment->tags as $tag)
            <x-filament::badge size="sm" color="gray">{{ $tag->name }}</x-filament::badge>
        @endforeach
    </div>

    <dl class="grid grid-cols-[auto_1fr] items-center gap-x-3 gap-y-1">
        <dt class="opacity-70">Pacijent</dt>
        <dd class="font-medium">{{ $known ? trim($patient->first_name.' '.$patient->last_name) : 'Pacijent' }}</dd>
        @if ($known && $patient->phone)
            <dt class="opacity-70">Telefon</dt>
            <dd>{{ $patient->phone }}</dd>
        @endif
        <dt class="opacity-70">Usluga</dt>
        <dd>{{ $appointment->service?->name }}</dd>
        <dt class="opacity-70">Djelatnik</dt>
        <dd><x-filament::badge size="sm" :color="$staffColor" class="w-fit">{{ $appointment->user?->name }}</x-filament::badge></dd>
        <dt class="opacity-70">Lokacija</dt>
        <dd><x-filament::badge size="sm" :color="\App\Filament\Support\LocationBadge::color($appointment->location)" class="w-fit">{{ $appointment->location?->name }}</x-filament::badge></dd>
        <dt class="opacity-70">Izvor</dt>
        <dd>{{ $appointment->source?->getLabel() }}</dd>
        @foreach ($appointment->custom_fields ?? [] as $field)
            <dt class="opacity-70">{{ $field['label'] ?? '' }}</dt>
            <dd>{{ is_bool($field['value'] ?? null) ? ($field['value'] ? 'Da' : 'Ne') : (is_array($field['value'] ?? null) ? implode(', ', $field['value']) : ($field['value'] ?? '')) }}</dd>
        @endforeach
    </dl>
    <div class="opacity-70">Klik otvara termin.</div>
</div>
