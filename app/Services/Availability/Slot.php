<?php

namespace App\Services\Availability;

use Carbon\CarbonImmutable;

/**
 * A bookable start time and the users who are free for it.
 */
final readonly class Slot
{
    /**
     * @param  CarbonImmutable  $start  in config('booking.timezone')
     * @param  list<int>  $userIds
     */
    public function __construct(
        public CarbonImmutable $start,
        public array $userIds,
    ) {}
}
