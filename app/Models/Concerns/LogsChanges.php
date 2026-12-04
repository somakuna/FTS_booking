<?php

namespace App\Models\Concerns;

use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Audit log for every model (docs/03-model-podataka.md → activity_log).
 *
 * Logs only changed attributes. Attributes listed in $activityRedacted are
 * logged by name only — their values never reach the activity log
 * (encrypted PII, secrets, passwords).
 *
 * @property array<int, string> $activityRedacted
 * @property array<int, string> $activityIgnored
 */
trait LogsChanges
{
    use LogsActivity {
        buildChanges as protected buildActivityChanges;
        resolveModelForLogging as protected resolveActivityModelForLogging;
    }

    public const REDACTED = '[redacted]';

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logAll()
            ->logExcept(['created_at', 'updated_at', ...$this->activityIgnoredAttributes()])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    /**
     * @return array<int, string>
     */
    public function activityRedactedAttributes(): array
    {
        return property_exists($this, 'activityRedacted') ? $this->activityRedacted : [];
    }

    /**
     * Attributes that are not logged at all (not even their name).
     *
     * @return array<int, string>
     */
    public function activityIgnoredAttributes(): array
    {
        return property_exists($this, 'activityIgnored') ? $this->activityIgnored : [];
    }

    /**
     * The package re-reads the row (fresh()) after every save. On "created"
     * there is nothing to compare, so the model as saved is enough (one query
     * less per insert). Updates keep fresh(): encrypted attributes would
     * otherwise all look changed.
     */
    protected function resolveModelForLogging(string $processingEvent): static
    {
        return $processingEvent === 'created' ? $this : $this->resolveActivityModelForLogging($processingEvent);
    }

    protected function buildChanges(string $processingEvent): array
    {
        $changes = $this->buildActivityChanges($processingEvent);

        foreach (['attributes', 'old'] as $set) {
            foreach ($this->activityRedactedAttributes() as $attribute) {
                if (array_key_exists($attribute, $changes[$set] ?? [])) {
                    $changes[$set][$attribute] = self::REDACTED;
                }
            }
        }

        return $changes;
    }
}
