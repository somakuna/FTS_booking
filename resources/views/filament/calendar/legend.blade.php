{{-- Legend above the calendar: status marks (CSS in admin theme), working hours, location colours. --}}
@php
    $locations = \App\Models\Location::query()->orderBy('sort')->get(['id', 'name', 'color']);
    $safeColor = fn (?string $c) => preg_match('/^#[0-9a-fA-F]{6}$/', (string) $c) ? $c : '#059669';
@endphp
<div class="space-y-2 text-sm text-gray-600 dark:text-gray-300">
    <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
        @foreach (\App\Enums\AppointmentStatus::cases() as $status)
            <span class="inline-flex items-center gap-1.5">
                <span class="fts-status-legend-mark fts-status-{{ $status->value }}" aria-hidden="true"></span>
                {{ $status->getLabel() }}
            </span>
        @endforeach
    </div>

    <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
        <span class="inline-flex items-center gap-1.5">
            <span class="fts-working-hours-legend" aria-hidden="true"></span>
            Radno vrijeme (dan i tjedan)
        </span>

        @if ($locations->count() > 1)
            @foreach ($locations as $location)
                <span class="inline-flex items-center gap-1.5">
                    <span class="inline-block size-3 rounded-sm" style="background-color: {{ $safeColor($location->color) }}" aria-hidden="true"></span>
                    {{ $location->name }}
                </span>
            @endforeach
        @endif
    </div>
</div>
