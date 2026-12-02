<?php

namespace App\Services\Availability;

use App\Models\Location;
use App\Models\User;
use App\Settings\BookingSettings;
use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * The online booking switch on three levels: global, location, user
 * (docs/04-dostupnost.md). A level is open when it is enabled and today is
 * not inside its pause [paused_from, paused_until]; the pause lifts itself
 * after paused_until. Only public booking is affected.
 */
final class OnlineBookingGate
{
    public function __construct(private BookingSettings $settings) {}

    public function isGloballyOpen(?CarbonImmutable $now = null): bool
    {
        return self::levelOpen(
            $this->settings->online_booking_enabled,
            $this->settings->online_booking_paused_from,
            $this->settings->online_booking_paused_until,
            $now,
        );
    }

    public function isLocationOpen(Location $location, ?CarbonImmutable $now = null): bool
    {
        return $location->is_active && self::levelOpen(
            $location->online_booking_enabled,
            $location->online_booking_paused_from,
            $location->online_booking_paused_until,
            $now,
        );
    }

    public function isUserOpen(User $user, ?CarbonImmutable $now = null): bool
    {
        return $user->is_active && ! $user->trashed() && self::levelOpen(
            $user->online_booking_enabled,
            $user->online_booking_paused_from,
            $user->online_booking_paused_until,
            $now,
        );
    }

    /** All three levels open for this (user, location) pair. */
    public function allows(User $user, Location $location, ?CarbonImmutable $now = null): bool
    {
        return $this->isGloballyOpen($now)
            && $this->isLocationOpen($location, $now)
            && $this->isUserOpen($user, $now);
    }

    public function globalMessage(): ?string
    {
        return $this->settings->online_booking_message;
    }

    private static function levelOpen(
        bool $enabled,
        DateTimeInterface|string|null $pausedFrom,
        DateTimeInterface|string|null $pausedUntil,
        ?CarbonImmutable $now,
    ): bool {
        if (! $enabled) {
            return false;
        }

        if ($pausedFrom === null && $pausedUntil === null) {
            return true;
        }

        $today = ($now ?? CarbonImmutable::now())->setTimezone(config('booking.timezone'))->toDateString();
        $from = self::date($pausedFrom) ?? '0000-01-01';
        $until = self::date($pausedUntil) ?? '9999-12-31';

        return ! ($from <= $today && $today <= $until);
    }

    private static function date(DateTimeInterface|string|null $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return $value instanceof DateTimeInterface ? $value->format('Y-m-d') : substr($value, 0, 10);
    }
}
