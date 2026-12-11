<?php

namespace App\Services\Availability;

use App\Models\Service;
use App\Settings\BookingSettings;
use Carbon\CarbonImmutable;

/**
 * Booking rules for a service: the service value wins, null = global setting
 * (docs/04-dostupnost.md). Rules apply only to public booking and the
 * patient's cancel link; staff can bypass them (outside_policy).
 */
final readonly class BookingPolicy
{
    private function __construct(
        private Service $service,
        private BookingSettings $settings,
    ) {}

    public static function for(Service $service): self
    {
        return new self($service, app(BookingSettings::class));
    }

    /** Minutes between slot starts, aligned from local midnight. */
    public function slotStep(): int
    {
        return max(1, $this->service->slot_step_minutes ?? $this->settings->slot_step_minutes);
    }

    /** Hours (real hours, not working hours). */
    public function minBookingNotice(): int
    {
        return $this->service->min_booking_notice_hours ?? $this->settings->min_booking_notice_hours;
    }

    /** Hours. */
    public function minCancelNotice(): int
    {
        return $this->service->min_cancel_notice_hours ?? $this->settings->min_cancel_notice_hours;
    }

    /** Days ahead (inclusive) a patient may book. */
    public function maxBookingDays(): int
    {
        return $this->service->max_booking_days ?? $this->settings->max_booking_days;
    }

    /** Earliest bookable start for a patient. */
    public function earliestStart(CarbonImmutable $now): CarbonImmutable
    {
        return $now->addHours($this->minBookingNotice());
    }

    /** Last bookable local date "Y-m-d". */
    public function lastBookableDate(CarbonImmutable $now): string
    {
        return $now->setTimezone(config('booking.timezone'))->addDays($this->maxBookingDays())->toDateString();
    }

    /**
     * From when the patient may confirm attendance online (global setting
     * confirm_window_hours, user request 11.12.2026.); null = any time.
     */
    public function confirmOpensAt(CarbonImmutable $start): ?CarbonImmutable
    {
        $hours = $this->settings->confirm_window_hours;

        return $hours > 0 ? $start->subHours($hours) : null;
    }

    public function confirmIsOpen(CarbonImmutable $start, CarbonImmutable $now): bool
    {
        $opens = $this->confirmOpensAt($start);

        return $opens === null || $now->gte($opens);
    }

    /** Whether a patient may still cancel an appointment starting at $start. */
    public function canCancel(CarbonImmutable $start, CarbonImmutable $now): bool
    {
        return $now->addHours($this->minCancelNotice())->lte($start);
    }
}
