<?php

namespace App\Models\Concerns;

use App\Services\Availability\AvailabilityService;

/**
 * Any change invalidates the cached availableDays()
 * (docs/04-dostupnost.md: cache key includes a version).
 */
trait BumpsAvailabilityVersion
{
    public static function bootBumpsAvailabilityVersion(): void
    {
        $bump = fn () => AvailabilityService::bumpVersion();

        static::saved($bump);
        static::deleted($bump);

        if (method_exists(static::class, 'restored')) {
            static::restored($bump);
        }
    }
}
