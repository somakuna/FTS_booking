<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\MyCalendar;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

class MyCalendarPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserCircle;

    protected static string|UnitEnum|null $navigationGroup = 'Rad';

    protected static ?int $navigationSort = 30;

    protected static ?string $navigationLabel = 'Moj kalendar';

    protected static ?string $title = 'Moj kalendar';

    protected static ?string $slug = 'moj-kalendar';

    protected function getHeaderWidgets(): array
    {
        return [MyCalendar::class];
    }

    public function getHeaderWidgetsColumns(): int|array
    {
        return 1;
    }
}
