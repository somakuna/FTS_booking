<?php

namespace App\Models;

use App\Models\Concerns\BumpsAvailabilityVersion;
use App\Models\Concerns\LogsChanges;
use App\Support\HexColor;
use Database\Factories\ServiceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

#[Fillable([
    'name',
    'slug',
    'description',
    'duration_minutes',
    'buffer_before_minutes',
    'buffer_after_minutes',
    'color',
    'is_active',
    'online_booking_enabled',
    'sort',
    'followup_after_days',
    'patient_instructions',
    'slot_step_minutes',
    'min_booking_notice_hours',
    'min_cancel_notice_hours',
    'max_booking_days',
    'max_per_day',
])]
class Service extends Model
{
    /** @use HasFactory<ServiceFactory> */
    use BumpsAvailabilityVersion, HasFactory, LogsChanges, SoftDeletes;

    /** DB defaults, mirrored so new models know them. */
    protected $attributes = [
        'buffer_before_minutes' => 0,
        'buffer_after_minutes' => 0,
        'color' => HexColor::DEFAULT,
        'is_active' => true,
        'online_booking_enabled' => true,
        'sort' => 0,
    ];

    protected static function booted(): void
    {
        static::saving(function (Service $service) {
            $service->slug = Str::slug($service->slug ?: $service->name);
        });
    }

    protected function casts(): array
    {
        return [
            'duration_minutes' => 'integer',
            'buffer_before_minutes' => 'integer',
            'buffer_after_minutes' => 'integer',
            'is_active' => 'boolean',
            'online_booking_enabled' => 'boolean',
            'sort' => 'integer',
            'followup_after_days' => 'integer',
            'slot_step_minutes' => 'integer',
            'min_booking_notice_hours' => 'integer',
            'min_cancel_notice_hours' => 'integer',
            'max_booking_days' => 'integer',
            'max_per_day' => 'integer',
        ];
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class);
    }

    /**
     * @return BelongsToMany<Location, $this>
     */
    public function locations(): BelongsToMany
    {
        return $this->belongsToMany(Location::class);
    }

    /**
     * @param  Builder<Service>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * Offered on the public page: active and not staff-only
     * (user request 18.12.2026.).
     *
     * @param  Builder<Service>  $query
     */
    public function scopeBookableOnline(Builder $query): void
    {
        $query->where('is_active', true)->where('online_booking_enabled', true);
    }

    /** Active, but entered only by staff. */
    public function isStaffOnly(): bool
    {
        return $this->is_active && ! $this->online_booking_enabled;
    }
}
