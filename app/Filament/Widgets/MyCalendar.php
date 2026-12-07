<?php

namespace App\Filament\Widgets;

use App\Models\User;
use Filament\Forms\Components\Field;
use Guava\Calendar\Enums\CalendarViewType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;

/**
 * "Moj kalendar": week view of the signed-in user only (docs/06-admin.md).
 */
class MyCalendar extends AppointmentsCalendar
{
    protected CalendarViewType $calendarView = CalendarViewType::TimeGridWeek;

    /** Own colour is the same everywhere; the location says more here. */
    public string $colorBy = 'location';

    protected function viewButtons(): string
    {
        return 'timeGridDay,timeGridWeek,dayGridMonth';
    }

    /**
     * Only the signed-in user, already loaded by the auth guard (no query).
     *
     * @return EloquentCollection<int, User>
     */
    protected function staff(): EloquentCollection
    {
        /** @var User $me */
        $me = auth()->user();

        return new EloquentCollection([$me]);
    }

    /**
     * @return Builder<User>
     */
    protected function staffQuery(): Builder
    {
        return User::query()->whereKey(auth()->id());
    }

    /**
     * Always only the signed-in user, whatever the filters say.
     *
     * @return array<string, mixed>
     */
    protected function activeFilters(): array
    {
        return [...parent::activeFilters(), 'user_ids' => [(int) auth()->id()]];
    }

    protected function defaultUserId(): ?int
    {
        return auth()->id();
    }

    /**
     * No staff filter here.
     *
     * @return list<Field>
     */
    protected function filterSchema(): array
    {
        return array_values(array_filter(parent::filterSchema(), fn ($field) => $field->getName() !== 'user_ids'));
    }
}
