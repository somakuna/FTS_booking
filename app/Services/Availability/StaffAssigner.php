<?php

namespace App\Services\Availability;

use App\Models\Appointment;
use Carbon\CarbonImmutable;

/**
 * staff_assignment = least_busy (docs/04-dostupnost.md → Dodjela korisnika):
 * fewest appointments that day, then that ISO week, then lowest id.
 */
class StaffAssigner
{
    /**
     * @param  list<int>  $userIds  users free for the slot
     * @return list<int> best first
     */
    public function order(array $userIds, CarbonImmutable $start): array
    {
        if (count($userIds) < 2) {
            return array_values($userIds);
        }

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
