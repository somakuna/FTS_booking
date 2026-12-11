<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\MyCalendar;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

class MyCalendarPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserCircle;

    protected static string|UnitEnum|null $navigationGroup = 'Rad';

    protected static ?int $navigationSort = 15; // right below "Moj dan" (user request 11.12.2026.)

    protected static ?string $navigationLabel = 'Moj kalendar';

    protected static ?string $title = 'Moj kalendar';

    /** Calendars use the full width (user request 11.12.2026.). */
    protected Width|string|null $maxContentWidth = Width::Full;

    protected static ?string $slug = 'moj-kalendar';

    protected function getFooterWidgets(): array
    {
        return [MyCalendar::class];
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
