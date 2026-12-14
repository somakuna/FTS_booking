<?php

namespace App\Models;

use App\Models\Concerns\BumpsAvailabilityVersion;
use App\Models\Concerns\HasOnlineBookingSwitch;
use App\Models\Concerns\LogsChanges;
use App\Support\HexColor;
use App\Support\Token;
use Database\Factories\UserFactory;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthentication;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthenticationRecovery;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use SensitiveParameter;

#[Fillable([
    'name',
    'email',
    'password',
    'color',
    'is_active',
    'notify_new_booking',
    'notify_cancellation',
    'notify_daily_agenda',
    'calendar_weekends',
])]
#[Hidden(['password', 'remember_token', 'app_authentication_secret', 'app_authentication_recovery_codes', 'calendar_feed_token_hash', 'calendar_feed_token_encrypted'])]
class User extends Authenticatable implements FilamentUser, HasAppAuthentication, HasAppAuthenticationRecovery
{
    /** @use HasFactory<UserFactory> */
    use BumpsAvailabilityVersion, HasFactory, HasOnlineBookingSwitch, LogsChanges, Notifiable, SoftDeletes;

    /** DB defaults, mirrored so new models know them. */
    protected $attributes = [
        'color' => HexColor::DEFAULT,
        'is_active' => true,
        'notify_new_booking' => false,
        'notify_cancellation' => false,
        'notify_daily_agenda' => false,
        'calendar_weekends' => true,
    ];

    /** @var array<int, string> */
    protected array $activityRedacted = ['password', 'app_authentication_secret', 'app_authentication_recovery_codes'];

    /** @var array<int, string> */
    protected array $activityIgnored = ['remember_token', 'calendar_feed_token_hash', 'calendar_feed_token_encrypted'];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'notify_new_booking' => 'boolean',
            'notify_cancellation' => 'boolean',
            'notify_daily_agenda' => 'boolean',
            'calendar_weekends' => 'boolean',
            'app_authentication_secret' => 'encrypted',
            'app_authentication_recovery_codes' => 'encrypted:array',
            'calendar_feed_token_encrypted' => 'encrypted',
        ];
    }

    /**
     * New secret link for the calendar subscription; the old one stops
     * working at once (docs/06-admin.md → Pretplata na kalendar).
     */
    public function regenerateCalendarFeed(): string
    {
        [$plain, $hash] = Token::generate();

        $this->forceFill(['calendar_feed_token_hash' => $hash, 'calendar_feed_token_encrypted' => $plain])->save();

        return $plain;
    }

    public function disableCalendarFeed(): void
    {
        $this->forceFill(['calendar_feed_token_hash' => null, 'calendar_feed_token_encrypted' => null])->save();
    }

    public function calendarFeedUrl(): ?string
    {
        return $this->calendar_feed_token_encrypted
            ? route('calendar.feed', ['token' => $this->calendar_feed_token_encrypted])
            : null;
    }

    public static function findByCalendarFeedToken(string $plain): ?self
    {
        return static::query()
            ->where('calendar_feed_token_hash', Token::hash($plain))
            ->where('is_active', true)
            ->first();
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
     * @return HasMany<MailLog, $this>
     */
    public function mailLogs(): HasMany
    {
        return $this->hasMany(MailLog::class);
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->is_active && ! $this->trashed();
    }

    public function getAppAuthenticationSecret(): ?string
    {
        return $this->app_authentication_secret;
    }

    public function saveAppAuthenticationSecret(#[SensitiveParameter] ?string $secret): void
    {
        $this->app_authentication_secret = $secret;
        $this->save();
    }

    public function getAppAuthenticationHolderName(): string
    {
        return $this->email;
    }

    /**
     * @return ?array<string>
     */
    public function getAppAuthenticationRecoveryCodes(): ?array
    {
        return $this->app_authentication_recovery_codes;
    }

    /**
     * @param  ?array<string>  $codes
     */
    public function saveAppAuthenticationRecoveryCodes(#[SensitiveParameter] ?array $codes): void
    {
        $this->app_authentication_recovery_codes = $codes;
        $this->save();
    }
}
