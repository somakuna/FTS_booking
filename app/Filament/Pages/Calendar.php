<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\AppointmentsCalendar;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * "Kalendar – osoblje": one column per staff member (docs/06-admin.md → Kalendar).
 */
class Calendar extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendar;

    protected static string|UnitEnum|null $navigationGroup = 'Rad';

    protected static ?int $navigationSort = 20;

    protected static ?string $navigationLabel = 'Kalendar – osoblje';

    protected static ?string $title = 'Kalendar – osoblje';

    /** Calendars use the full width (user request 11.12.2026.). */
    protected Width|string|null $maxContentWidth = Width::Full;

    protected static ?string $slug = 'kalendar';

    protected function getFooterWidgets(): array
    {
        return [AppointmentsCalendar::class];
    }

    /** Legend of the status marks (above the calendar, which is a footer widget). */
    public function content(Schema $schema): Schema
    {
        return $schema->components([View::make('filament.calendar.legend')]);
    }

    public function getFooterWidgetsColumns(): int|array
    {
        return 1;
    }
}
