<?php

namespace App\Listeners;

use App\Services\Availability\AvailabilityService;
use Spatie\LaravelSettings\Events\SavingSettings;

/**
 * Audit log for spatie/laravel-settings (docs/03-model-podataka.md → activity_log).
 * Settings hold no patient data, so values are logged.
 */
class LogSettingsChanges
{
    public function handle(SavingSettings $event): void
    {
        $old = $event->originalValues?->all() ?? [];
        $new = $event->properties->all();

        $changed = array_keys(array_filter(
            $new,
            fn (mixed $value, string $key) => ! array_key_exists($key, $old) || $old[$key] !== $value,
            ARRAY_FILTER_USE_BOTH,
        ));

        if ($changed === []) {
            return;
        }

        // Rules and switches change availability.
        AvailabilityService::bumpVersion();

        activity('settings')
            ->event('updated')
            ->withChanges([
                'attributes' => array_intersect_key($new, array_flip($changed)),
                'old' => array_intersect_key($old, array_flip($changed)),
            ])
            ->log($event->settings::group());
    }
}
