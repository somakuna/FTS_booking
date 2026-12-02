<?php

namespace App\Filament\Widgets;

use App\Enums\AppointmentSource;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use Carbon\CarbonImmutable;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Database\Eloquent\Builder;

class MyDayStats extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    protected ?string $pollingInterval = null;

    protected function getStats(): array
    {
        $tz = config('booking.timezone');
        $today = CarbonImmutable::now($tz)->startOfDay();
        $active = array_map(fn (AppointmentStatus $s) => $s->value, AppointmentStatus::shownByDefault());

        $mineToday = self::between($today, $today->addDay())
            ->where('user_id', auth()->id())
            ->whereIn('status', $active)
            ->count();

        $tomorrowUnconfirmed = self::between($today->addDay(), $today->addDays(2))
            ->where('status', AppointmentStatus::Booked->value)
            ->count();

        $newOnline = Appointment::query()
            ->where('source', AppointmentSource::Online->value)
            ->where('created_at', '>=', $today->subDay()->utc()->format('Y-m-d H:i:s'))
            ->count();

        return [
            Stat::make('Moji termini danas', $mineToday),
            Stat::make('Sutra nisu potvrdili dolazak', $tomorrowUnconfirmed)
                ->color($tomorrowUnconfirmed > 0 ? 'warning' : 'gray'),
            Stat::make('Nove online rezervacije od jučer', $newOnline)
                ->color('primary'),
        ];
    }

    /**
     * @return Builder<Appointment>
     */
    public static function between(CarbonImmutable $from, CarbonImmutable $until): Builder
    {
        return Appointment::query()
            ->where('starts_at', '>=', $from->utc()->format('Y-m-d H:i:s'))
            ->where('starts_at', '<', $until->utc()->format('Y-m-d H:i:s'));
    }
}
