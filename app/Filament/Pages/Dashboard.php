<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\MyDayStats;
use App\Filament\Widgets\MyTodayAppointments;
use App\Filament\Widgets\TomorrowUnconfirmed;
use BackedEnum;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * "Moj dan" (docs/06-admin.md): today's appointments of the signed-in user
 * with quick actions, tomorrow's unconfirmed appointments, new online
 * bookings since yesterday.
 */
class Dashboard extends BaseDashboard
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSun;

    protected static string|UnitEnum|null $navigationGroup = 'Rad';

    protected static ?int $navigationSort = 10;

    protected static ?string $navigationLabel = 'Moj dan';

    protected static ?string $title = 'Moj dan';

    public function getWidgets(): array
    {
        return [
            MyDayStats::class,
            MyTodayAppointments::class,
            TomorrowUnconfirmed::class,
        ];
    }

    public function getColumns(): int|array
    {
        return 1;
    }
}
