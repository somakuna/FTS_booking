<?php

namespace App\Providers;

use App\Support\CroatianNoun;
use Carbon\CarbonImmutable;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\TimePicker;
use Filament\Schemas\Schema;
use Filament\Support\Facades\FilamentTimezone;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /** Light grey (slate-400) in every shade: the "?" should not catch the eye. */
    private const TIP_COLOR = [
        50 => 'oklch(0.704 0.04 256.788)', 100 => 'oklch(0.704 0.04 256.788)', 200 => 'oklch(0.704 0.04 256.788)',
        300 => 'oklch(0.704 0.04 256.788)', 400 => 'oklch(0.704 0.04 256.788)', 500 => 'oklch(0.704 0.04 256.788)',
        600 => 'oklch(0.704 0.04 256.788)', 700 => 'oklch(0.704 0.04 256.788)', 800 => 'oklch(0.704 0.04 256.788)',
        900 => 'oklch(0.704 0.04 256.788)', 950 => 'oklch(0.704 0.04 256.788)',
    ];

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

        // State is a plain calendar date "Y-m-d" (the default would be "Y-m-d H:i:s").
        DatePicker::configureUsing(fn (DatePicker $picker) => $picker
            ->format('Y-m-d')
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

        // Every option explains itself (description + example), see CLAUDE.md:
        // ->tip('Što radi. Primjer: …')
        $tipColor = self::TIP_COLOR;

        Field::macro('tip', function (string $text) use ($tipColor): Field {
            /** @var Field $this */
            return $this->hintIcon(Heroicon::OutlinedQuestionMarkCircle, tooltip: $text)
                ->hintColor($tipColor);
        });

        foreach ([Table::class, Schema::class] as $component) {
            $component::configureUsing(fn (Table|Schema $c) => $c
                ->defaultDateDisplayFormat('d.m.Y.')
                ->defaultDateTimeDisplayFormat('d.m.Y. H:i')
                ->defaultTimeDisplayFormat('H:i'));
        }

        // Croatian cases: "Dodaj lokaciju", not "Dodaj lokacija" (CroatianNoun).
        CreateAction::configureUsing(fn (CreateAction $action) => $action
            ->label(fn (CreateAction $action): string => 'Dodaj '.CroatianNoun::accusative($action->getModelLabel()))
            ->modalHeading(fn (CreateAction $action): string => 'Dodaj '.CroatianNoun::accusative($action->getModelLabel())));

        Table::configureUsing(fn (Table $table) => $table
            ->emptyStateHeading(function (Table $table): string {
                $genitive = CroatianNoun::genitivePlural($table->getPluralModelLabel());

                return $genitive ? 'Nema '.$genitive : 'Nema zapisa';
            }));
    }
}
