<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\LocationsCalendar;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * "Kalendar – lokacije": one column per location, appointments in the staff
 * member's colour (user request 11.12.2026., docs/06-admin.md → Kalendar).
 */
class LocationsCalendarPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMapPin;

    protected static string|UnitEnum|null $navigationGroup = 'Rad';

    protected static ?int $navigationSort = 21;

    protected static ?string $navigationLabel = 'Kalendar – lokacije';

    protected static ?string $title = 'Kalendar – lokacije';

    /** Calendars use the full width (user request 11.12.2026.). */
    protected Width|string|null $maxContentWidth = Width::Full;

    protected static ?string $slug = 'kalendar-lokacije';

    protected function getFooterWidgets(): array
    {
        return [LocationsCalendar::class];
    }

    /** Status marks and staff colours (above the calendar, which is a footer widget). */
    public function content(Schema $schema): Schema
    {
        return $schema->components([View::make('filament.calendar.legend')->viewData(['colors' => 'staff'])]);
    }

    public function getFooterWidgetsColumns(): int|array
    {
        return 1;
    }
}
