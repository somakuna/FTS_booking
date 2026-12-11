{{-- Legend above the calendar: status marks (CSS in admin theme), working hours, location colours
     ($colors = 'staff': staff colours, for "Kalendar – lokacije"). --}}
@php
    $byStaff = ($colors ?? 'locations') === 'staff';
    $swatches = $byStaff
        ? \App\Models\User::query()->where('is_active', true)->whereHas('services')->orderBy('name')->get(['id', 'name', 'color'])
        : \App\Models\Location::query()->orderBy('sort')->get(['id', 'name', 'color']);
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

        @if ($byStaff || $swatches->count() > 1)
            @foreach ($swatches as $swatch)
                <span class="inline-flex items-center gap-1.5">
                    <span class="inline-block size-3 rounded-sm" style="background-color: {{ \App\Support\HexColor::orDefault($swatch->color) }}" aria-hidden="true"></span>
                    {{ $swatch->name }}
                </span>
            @endforeach
        @endif
    </div>
</div>
