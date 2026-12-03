<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\AppointmentsCalendar;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

class Calendar extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendar;

    protected static string|UnitEnum|null $navigationGroup = 'Rad';

    protected static ?int $navigationSort = 20;

    protected static ?string $navigationLabel = 'Kalendar';

    protected static ?string $title = 'Kalendar';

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
