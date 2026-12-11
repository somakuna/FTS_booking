{{-- Hover card of a calendar event (user request 11.12.2026.). Rendered on the server, values escaped;
     shown by x-tooltip in AppointmentsCalendar::eventContent(). --}}
@php
    /** @var \App\Models\Appointment $appointment */
    $tz = config('booking.timezone');
    $start = $appointment->starts_at->setTimezone($tz);
    $patient = $appointment->patient;
    $known = $patient && ! $patient->isAnonymized();
    $tags = $appointment->tags->pluck('name')->filter()->implode(', ');
@endphp
<div class="fts-event-card space-y-1.5 p-1 text-start text-xs leading-snug">
    <div class="text-sm font-semibold">
        {{ \App\Support\CroatianDate::dayAndDate($start) }}, {{ $start->format('H:i') }}–{{ $appointment->ends_at->setTimezone($tz)->format('H:i') }}
    </div>
    <div class="font-medium">{{ $appointment->status->getLabel() }}@if ($appointment->outside_policy) · izvan rasporeda @endif</div>
    <dl class="grid grid-cols-[auto_1fr] gap-x-3 gap-y-0.5">
        <dt class="opacity-70">Pacijent</dt>
        <dd>{{ $known ? trim($patient->first_name.' '.$patient->last_name) : 'Pacijent' }}</dd>
        @if ($known && $patient->phone)
            <dt class="opacity-70">Telefon</dt>
            <dd>{{ $patient->phone }}</dd>
        @endif
        <dt class="opacity-70">Usluga</dt>
        <dd>{{ $appointment->service?->name }}</dd>
        <dt class="opacity-70">Djelatnik</dt>
        <dd>{{ $appointment->user?->name }}</dd>
        <dt class="opacity-70">Lokacija</dt>
        <dd>{{ $appointment->location?->name }}</dd>
        <dt class="opacity-70">Izvor</dt>
        <dd>{{ $appointment->source?->getLabel() }}@if ($appointment->followup_of_id) · kontrola @endif</dd>
        @if ($tags !== '')
            <dt class="opacity-70">Tagovi</dt>
            <dd>{{ $tags }}</dd>
        @endif
        @foreach ($appointment->custom_fields ?? [] as $field)
            <dt class="opacity-70">{{ $field['label'] ?? '' }}</dt>
            <dd>{{ is_bool($field['value'] ?? null) ? ($field['value'] ? 'Da' : 'Ne') : (is_array($field['value'] ?? null) ? implode(', ', $field['value']) : ($field['value'] ?? '')) }}</dd>
        @endforeach
    </dl>
    <div class="opacity-70">Klik otvara termin.</div>
</div>
