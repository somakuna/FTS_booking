<?php

namespace App\Providers;

use Carbon\CarbonImmutable;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TimePicker;
use Filament\Schemas\Schema;
use Filament\Support\Facades\FilamentTimezone;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Date::use(CarbonImmutable::class);

        // N+1 guard: outside production a lazy-loaded relation on a model
        // from a collection throws, so every list eager loads what it shows.
        Model::preventLazyLoading(! $this->app->isProduction());

        // docs/10-sigurnost-gdpr.md: strong staff passwords.
        Password::defaults(fn () => Password::min(12)->uncompromised());

        $this->configureFilament();
    }

    /**
     * Croatian date formats; UTC datetimes are shown in Europe/Zagreb.
     * Date-only and local-time fields are not shifted (they are already local).
     */
    private function configureFilament(): void
    {
        FilamentTimezone::set(config('booking.timezone'));

        DatePicker::configureUsing(fn (DatePicker $picker) => $picker
            ->native(false)
            ->displayFormat('d.m.Y.')
            ->firstDayOfWeek(1));

        // Work schedule times are wall-clock times: no timezone conversion.
        // Always 24-hour: the native input follows the browser locale (AM/PM).
        TimePicker::configureUsing(fn (TimePicker $picker) => $picker
            ->native(false)
            ->displayFormat('H:i')
            ->seconds(false)
            ->timezone(config('app.timezone')));

        foreach ([Table::class, Schema::class] as $component) {
            $component::configureUsing(fn (Table|Schema $c) => $c
                ->defaultDateDisplayFormat('d.m.Y.')
                ->defaultDateTimeDisplayFormat('d.m.Y. H:i')
                ->defaultTimeDisplayFormat('H:i'));
        }
    }
}
