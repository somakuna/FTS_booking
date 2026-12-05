<?php

namespace App\Models;

use App\Models\Concerns\BumpsAvailabilityVersion;
use App\Models\Concerns\HasOnlineBookingSwitch;
use App\Models\Concerns\LogsChanges;
use App\Support\HexColor;
use Database\Factories\LocationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

#[Fillable([
    'name',
    'slug',
    'address',
    'map_url',
    'phone',
    'email',
    'arrival_instructions',
    'what_to_bring',
    'color',
    'is_active',
    'sort',
])]
class Location extends Model
{
    /** @use HasFactory<LocationFactory> */
    use BumpsAvailabilityVersion, HasFactory, HasOnlineBookingSwitch, LogsChanges, SoftDeletes;

    /** DB defaults, mirrored so new models know them. */
    protected $attributes = [
        'color' => HexColor::DEFAULT,
        'is_active' => true,
        'sort' => 0,
    ];

    protected static function booted(): void
    {
        static::saving(function (Location $location) {
            $location->slug = Str::slug($location->slug ?: $location->name);
        });
    }

    protected function casts(): array
    {
        return [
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
     * @return HasMany<WorkSchedule, $this>
     */
    public function workSchedules(): HasMany
    {
        return $this->hasMany(WorkSchedule::class);
    }

    /**
     * @param  Builder<Location>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }
}
