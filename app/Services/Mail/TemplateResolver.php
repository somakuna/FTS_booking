<?php

namespace App\Services\Mail;

use App\Enums\MailEvent;
use App\Models\EmailTemplate;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Picks the most specific active template (docs/08-emailovi.md → Odabir
 * predloška): service + location → service → location → global.
 */
final class TemplateResolver
{
    public function resolve(MailEvent $event, ?int $serviceId = null, ?int $locationId = null, ?int $offsetMinutes = null): ?EmailTemplate
    {
        return $this->candidates($event, $serviceId, $locationId)
            ->when($offsetMinutes !== null, fn (Collection $c) => $c->where('offset_minutes', $offsetMinutes))
            ->sortByDesc(fn (EmailTemplate $t) => [self::specificity($t), -$t->id])
            ->first();
    }

    /**
     * Offsets (minutes) of active reminder templates; each offset is one
     * reminder.
     *
     * @return list<int>
     */
    public function reminderOffsets(): array
    {
        return EmailTemplate::query()
            ->where('event', MailEvent::Reminder->value)
            ->where('is_active', true)
            ->whereNotNull('offset_minutes')
            ->distinct()
            ->orderByDesc('offset_minutes')
            ->pluck('offset_minutes')
            ->map(fn ($m) => (int) $m)
            ->all();
    }

    /**
     * @return Collection<int, EmailTemplate>
     */
    private function candidates(MailEvent $event, ?int $serviceId, ?int $locationId): Collection
    {
        return EmailTemplate::query()
            ->where('event', $event->value)
            ->where('is_active', true)
            ->where(fn (Builder $q) => $q->whereNull('service_id')->when($serviceId, fn (Builder $q) => $q->orWhere('service_id', $serviceId)))
            ->where(fn (Builder $q) => $q->whereNull('location_id')->when($locationId, fn (Builder $q) => $q->orWhere('location_id', $locationId)))
            ->get();
    }

    private static function specificity(EmailTemplate $template): int
    {
        return ($template->service_id ? 2 : 0) + ($template->location_id ? 1 : 0);
    }
}
