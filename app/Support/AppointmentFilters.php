<?php

namespace App\Support;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Tag;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Filters shared by the calendar, the agenda and its print view
 * (docs/06-admin.md). Dates are local (Europe/Zagreb) calendar dates and
 * are turned into a UTC range here.
 *
 * Keys: from, until (Y-m-d, inclusive), location_ids, user_ids,
 * service_ids, statuses (values; empty = AppointmentStatus::shownByDefault()),
 * tag_ids.
 */
final class AppointmentFilters
{
    /**
     * @param  Builder<Appointment>  $query
     * @param  array<string, mixed>  $filters
     * @return Builder<Appointment>
     */
    public static function apply(Builder $query, array $filters): Builder
    {
        $tz = config('booking.timezone');

        if (filled($filters['from'] ?? null)) {
            $query->where('starts_at', '>=', CarbonImmutable::parse($filters['from'], $tz)->startOfDay()->utc()->format('Y-m-d H:i:s'));
        }

        if (filled($filters['until'] ?? null)) {
            $query->where('starts_at', '<', CarbonImmutable::parse($filters['until'], $tz)->startOfDay()->addDay()->utc()->format('Y-m-d H:i:s'));
        }

        foreach (['location_ids' => 'location_id', 'user_ids' => 'user_id', 'service_ids' => 'service_id'] as $key => $column) {
            if (filled($filters[$key] ?? null)) {
                $query->whereIn($column, (array) $filters[$key]);
            }
        }

        $statuses = array_filter((array) ($filters['statuses'] ?? []));

        $query->whereIn('status', $statuses !== []
            ? $statuses
            : array_map(fn (AppointmentStatus $s) => $s->value, AppointmentStatus::shownByDefault()));

        if (filled($filters['tag_ids'] ?? null)) {
            $query->withAnyTags(Tag::query()->whereKey((array) $filters['tag_ids'])->get(), Tag::TYPE_APPOINTMENT);
        }

        return $query;
    }

    /**
     * Only the known keys, with scalar ids — safe to put into a URL
     * (no patient data).
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public static function clean(array $filters): array
    {
        $clean = [];

        foreach (['from', 'until'] as $key) {
            if (is_string($filters[$key] ?? null) && preg_match('/^\d{4}-\d{2}-\d{2}($|[ T])/', $filters[$key])) {
                $clean[$key] = LocalDateTime::date($filters[$key]);
            }
        }

        foreach (['location_ids', 'user_ids', 'service_ids', 'tag_ids'] as $key) {
            $ids = array_values(array_filter(array_map('intval', (array) ($filters[$key] ?? []))));

            if ($ids !== []) {
                $clean[$key] = $ids;
            }
        }

        $statuses = array_values(array_filter(
            array_map(fn ($s) => $s instanceof AppointmentStatus ? $s->value : $s, (array) ($filters['statuses'] ?? [])),
            fn ($s) => is_string($s) && AppointmentStatus::tryFrom($s),
        ));

        if ($statuses !== []) {
            $clean['statuses'] = $statuses;
        }

        return $clean;
    }
}
