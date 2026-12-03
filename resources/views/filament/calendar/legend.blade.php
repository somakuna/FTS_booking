{{-- Legend for the status marks in the calendar corners (CSS in admin theme). --}}
<div class="flex flex-wrap items-center gap-x-4 gap-y-2 text-sm text-gray-600 dark:text-gray-300">
    @foreach (\App\Enums\AppointmentStatus::cases() as $status)
        <span class="inline-flex items-center gap-1.5">
            <span class="fts-status-legend-mark fts-status-{{ $status->value }}" aria-hidden="true"></span>
            {{ $status->getLabel() }}
        </span>
    @endforeach
</div>
