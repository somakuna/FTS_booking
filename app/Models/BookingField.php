<?php

namespace App\Models;

use App\Enums\FieldType;
use App\Models\Concerns\LogsChanges;
use Database\Factories\BookingFieldFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;

/**
 * Extra questions on the booking form (docs/03-model-podataka.md).
 * Answers are stored on the appointment as a snapshot (label copied), so
 * renaming or deleting a field never changes past appointments.
 *
 * @property FieldType $type
 * @property ?list<string> $options
 */
class BookingField extends Model
{
    /** @use HasFactory<BookingFieldFactory> */
    use HasFactory, LogsChanges, SoftDeletes;

    protected $fillable = ['label', 'help_text', 'type', 'options', 'is_required', 'applies_to_all_services', 'is_active', 'sort'];

    protected $attributes = [
        'is_required' => false,
        'applies_to_all_services' => true,
        'is_active' => true,
        'sort' => 0,
    ];

    protected function casts(): array
    {
        return [
            'type' => FieldType::class,
            'options' => 'array',
            'is_required' => 'boolean',
            'applies_to_all_services' => 'boolean',
            'is_active' => 'boolean',
            'sort' => 'integer',
        ];
    }

    /**
     * @return BelongsToMany<Service, $this>
     */
    public function services(): BelongsToMany
    {
        return $this->belongsToMany(Service::class);
    }

    /**
     * Active fields shown for a service, in display order.
     *
     * @param  Builder<BookingField>  $query
     */
    public function scopeForService(Builder $query, Service $service): void
    {
        $query->where('is_active', true)
            ->where(fn (Builder $q) => $q
                ->where('applies_to_all_services', true)
                ->orWhereHas('services', fn (Builder $q) => $q->whereKey($service->id)))
            ->orderBy('sort')
            ->orderBy('id');
    }

    /**
     * Snapshot for appointments.custom_fields: {field_id: {label, value}}.
     * Unknown fields and empty answers are dropped.
     *
     * @param  array<int|string, mixed>  $answers  field id => value
     * @return array<string, array{label: string, value: mixed}>
     */
    public static function snapshot(Service $service, array $answers): array
    {
        /** @var Collection<int, BookingField> $fields */
        $fields = self::query()->forService($service)->get();
        $snapshot = [];

        foreach ($fields as $field) {
            $value = $answers[$field->id] ?? $answers[(string) $field->id] ?? null;

            if ($field->type === FieldType::Checkbox) {
                $value = (bool) $value;
            } elseif (is_string($value)) {
                $value = trim($value);
            }

            if ($value === null || $value === '' || $value === false && ! $field->is_required) {
                continue;
            }

            $snapshot[(string) $field->id] = ['label' => $field->label, 'value' => $value];
        }

        return $snapshot;
    }
}
