<?php

namespace App\Services\Availability;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Patient;
use App\Settings\BookingSettings;
use Carbon\CarbonImmutable;

/**
 * Order of free staff for an online booking (docs/04-dostupnost.md →
 * Dodjela korisnika), setting `staff_assignment`:
 *  - `previous_staff` (default): staff the patient actually visited before
 *    (arrived/completed, most recent first), then the rest by least_busy;
 *  - `least_busy`: fewest appointments that day, then that ISO week, then
 *    lowest id.
 * Only users free for the slot are passed in, so a busy previous staff
 * member simply drops out.
 */
class StaffAssigner
{
    public const PREVIOUS_STAFF = 'previous_staff';

    public const LEAST_BUSY = 'least_busy';

    public const OPTIONS = [
        self::PREVIOUS_STAFF => 'Djelatnik kod kojeg je pacijent već bio, inače najmanje zauzet',
        self::LEAST_BUSY => 'Najmanje zauzet',
    ];

    /**
     * @param  list<int>  $userIds  users free for the slot
     * @return list<int> best first
     */
    public function order(array $userIds, CarbonImmutable $start, ?Patient $patient = null): array
    {
        if (count($userIds) < 2) {
            return array_values($userIds);
        }

        $previous = $patient && app(BookingSettings::class)->staff_assignment === self::PREVIOUS_STAFF
            ? $this->previousStaff($patient, $userIds)
            : [];

        return array_values(array_unique([...$previous, ...$this->leastBusy($userIds, $start)]));
    }

    /**
     * Staff among $userIds the patient visited, most recent visit first.
     *
     * @param  list<int>  $userIds
     * @return list<int>
     */
    public function previousStaff(Patient $patient, array $userIds): array
    {
        if (! $patient->exists) {
            return [];
        }

        return Appointment::query()
            ->where('patient_id', $patient->id)
            ->whereIn('user_id', $userIds)
            ->whereIn('status', [AppointmentStatus::Arrived->value, AppointmentStatus::Completed->value])
            ->selectRaw('user_id, MAX(starts_at) as last_visit')
            ->groupBy('user_id')
            ->orderByDesc('last_visit')
            ->pluck('user_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * @param  list<int>  $userIds
     * @return list<int>
     */
    private function leastBusy(array $userIds, CarbonImmutable $start): array
    {
        $tz = config('booking.timezone');
        $local = $start->setTimezone($tz);
        $dayStart = $local->startOfDay();
        $weekStart = $local->startOfWeek(CarbonImmutable::MONDAY);

        $perDay = $this->counts($userIds, $dayStart, $dayStart->addDay());
        $perWeek = $this->counts($userIds, $weekStart, $weekStart->addWeek());

        $ordered = array_values($userIds);

        usort($ordered, fn (int $a, int $b) => [$perDay[$a] ?? 0, $perWeek[$a] ?? 0, $a] <=> [$perDay[$b] ?? 0, $perWeek[$b] ?? 0, $b]);

        return $ordered;
    }

    /**
     * @param  list<int>  $userIds
     * @return array<int, int>
     */
    private function counts(array $userIds, CarbonImmutable $from, CarbonImmutable $until): array
    {
        return Appointment::query()
            ->whereIn('user_id', $userIds)
            ->occupying()
            ->where('starts_at', '>=', $from->utc()->format('Y-m-d H:i:s'))
            ->where('starts_at', '<', $until->utc()->format('Y-m-d H:i:s'))
            ->selectRaw('user_id, COUNT(*) as total')
            ->groupBy('user_id')
            ->pluck('total', 'user_id')
            ->map(fn ($n) => (int) $n)
            ->all();
    }
}
