<?php

namespace App\Models;

use App\Models\Concerns\LogsChanges;
use App\Services\CipherSweet\NormalizeEmail;
use App\Services\CipherSweet\NormalizeName;
use App\Services\CipherSweet\NormalizePhone;
use App\Services\CipherSweet\Prefix3;
use App\Services\Patients\PhoneNormalizer;
use Carbon\CarbonImmutable;
use Database\Factories\PatientFactory;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use ParagonIE\CipherSweet\BlindIndex;
use ParagonIE\CipherSweet\EncryptedRow;
use Spatie\LaravelCipherSweet\Concerns\UsesCipherSweet;
use Spatie\LaravelCipherSweet\Contracts\CipherSweetEncrypted;
use Spatie\Tags\HasTags;

/**
 * Patient. PII is CipherSweet-encrypted with blind indexes
 * (docs/07-pacijenti.md). Never query PII columns directly
 * (CLAUDE.md rule 6) — use App\Services\Patients\PatientSearch.
 *
 * @property ?string $first_name
 * @property ?string $last_name
 * @property ?string $email
 * @property ?string $phone
 * @property ?string $date_of_birth "Y-m-d"
 */
class Patient extends Model implements CipherSweetEncrypted
{
    /** @use HasFactory<PatientFactory> */
    use HasFactory, HasTags, LogsChanges, SoftDeletes, UsesCipherSweet;

    public const PII = ['first_name', 'last_name', 'email', 'phone', 'date_of_birth'];

    protected $fillable = [
        'first_name',
        'last_name',
        'email',
        'phone',
        'date_of_birth',
        'privacy_consent_at',
        'last_activity_at',
    ];

    /** Contact given at an online booking that differs from the stored one. */
    public const PENDING_CONTACT = ['pending_email', 'pending_phone'];

    /** Patient tag while a pending contact waits for staff. */
    public const CHECK_CONTACT_TAG = 'provjeri-kontakt';

    /** Audit log: names of changed PII fields only, never values. */
    protected array $activityRedacted = [...self::PII, ...self::PENDING_CONTACT];

    public static function configureCipherSweet(EncryptedRow $encryptedRow): void
    {
        $encryptedRow
            ->addOptionalTextField('first_name')
            ->addBlindIndex('first_name', new BlindIndex('first_name_idx', [new NormalizeName], 16, self::fastHash()))
            ->addBlindIndex('first_name', new BlindIndex('first_name_prefix_idx', [new NormalizeName, new Prefix3], 12, self::fastHash()))
            ->addOptionalTextField('last_name')
            ->addBlindIndex('last_name', new BlindIndex('last_name_idx', [new NormalizeName], 16, self::fastHash()))
            ->addBlindIndex('last_name', new BlindIndex('last_name_prefix_idx', [new NormalizeName, new Prefix3], 12, self::fastHash()))
            ->addOptionalTextField('email')
            ->addBlindIndex('email', new BlindIndex('email_idx', [new NormalizeEmail], 32, self::fastHash()))
            ->addOptionalTextField('phone')
            ->addBlindIndex('phone', new BlindIndex('phone_idx', [new NormalizePhone], 32, self::fastHash()))
            ->addOptionalTextField('date_of_birth')
            ->addBlindIndex('date_of_birth', new BlindIndex('dob_idx', [], 32, self::fastHash()))
            // Contact from an online booking, waiting for staff (no search on it).
            ->addOptionalTextField('pending_email')
            ->addOptionalTextField('pending_phone');
    }

    /** Slow (Argon2id) unless explicitly switched off — see config/booking.php. */
    private static function fastHash(): bool
    {
        return (bool) config('booking.fast_blind_index');
    }

    protected function casts(): array
    {
        return [
            'privacy_consent_at' => 'immutable_datetime',
            'last_activity_at' => 'immutable_datetime',
            'anonymized_at' => 'immutable_datetime',
        ];
    }

    /**
     * Stored as "Y-m-d" so the blind index matches any input format.
     */
    protected function dateOfBirth(): Attribute
    {
        return Attribute::make(
            set: fn (mixed $value) => match (true) {
                $value === null || $value === '' => null,
                $value instanceof DateTimeInterface => $value->format('Y-m-d'),
                default => self::parseDate((string) $value),
            },
        );
    }

    protected function email(): Attribute
    {
        return Attribute::make(set: fn (?string $value) => blank($value) ? null : trim($value));
    }

    protected function firstName(): Attribute
    {
        return Attribute::make(set: fn (?string $value) => blank($value) ? null : trim(preg_replace('/\s+/u', ' ', $value)));
    }

    protected function lastName(): Attribute
    {
        return Attribute::make(set: fn (?string $value) => blank($value) ? null : trim(preg_replace('/\s+/u', ' ', $value)));
    }

    protected function phone(): Attribute
    {
        return Attribute::make(set: fn (?string $value) => blank($value) ? null : trim($value));
    }

    /** "Prezime Ime" for lists. */
    protected function fullName(): Attribute
    {
        return Attribute::get(fn () => $this->isAnonymized()
            ? 'Anonimizirani pacijent #'.$this->id
            : trim(($this->last_name ?? '').' '.($this->first_name ?? '')));
    }

    public function isAnonymized(): bool
    {
        return $this->anonymized_at !== null;
    }

    /**
     * Contact given at an online booking that differs from the stored one:
     * kept aside (the record is never overwritten from the public form) and
     * the patient gets the "provjeri-kontakt" tag. Returns false when there
     * is nothing new (same contact, or the same one already waiting).
     */
    public function notePendingContact(string $email, string $phone): bool
    {
        $email = trim($email);
        $phone = trim($phone);
        $pendingEmail = mb_strtolower($email) !== mb_strtolower((string) $this->email) && $email !== '' ? $email : null;
        $pendingPhone = PhoneNormalizer::normalize($phone) !== PhoneNormalizer::normalize($this->phone) && $phone !== '' ? $phone : null;

        if ($pendingEmail === null && $pendingPhone === null) {
            return false;
        }

        $alreadyWaiting = mb_strtolower((string) $pendingEmail) === mb_strtolower((string) $this->pending_email)
            && PhoneNormalizer::normalize($pendingPhone) === PhoneNormalizer::normalize($this->pending_phone);

        if (! $alreadyWaiting) {
            $this->forceFill(['pending_email' => $pendingEmail, 'pending_phone' => $pendingPhone])->save();
        }

        $this->attachTag(self::CHECK_CONTACT_TAG, Tag::TYPE_PATIENT);

        return ! $alreadyWaiting;
    }

    public function hasPendingContact(): bool
    {
        return filled($this->pending_email) || filled($this->pending_phone);
    }

    /**
     * Staff decided: take over the chosen fields ("email", "phone") from the
     * pending contact, drop the rest, remove the tag.
     *
     * @param  list<string>  $takeOver
     */
    public function resolvePendingContact(array $takeOver = []): void
    {
        foreach (array_intersect($takeOver, ['email', 'phone']) as $field) {
            if (filled($this->{"pending_{$field}"})) {
                $this->{$field} = $this->{"pending_{$field}"};
            }
        }

        if ($this->hasPendingContact()) {
            $this->forceFill(['pending_email' => null, 'pending_phone' => null]);
        }

        if ($this->isDirty()) {
            $this->save();
        }

        $this->detachTag(self::CHECK_CONTACT_TAG, Tag::TYPE_PATIENT);
    }

    public function dateOfBirthAsDate(): ?CarbonImmutable
    {
        return $this->date_of_birth ? CarbonImmutable::createFromFormat('!Y-m-d', $this->date_of_birth) : null;
    }

    /**
     * @return HasMany<Appointment, $this>
     */
    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }

    /**
     * @return HasMany<MailLog, $this>
     */
    public function mailLogs(): HasMany
    {
        return $this->hasMany(MailLog::class);
    }

    /**
     * @return MorphMany<Comment, $this>
     */
    public function comments(): MorphMany
    {
        return $this->morphMany(Comment::class, 'commentable');
    }

    /**
     * @return BelongsTo<Patient, $this>
     */
    public function mergedInto(): BelongsTo
    {
        return $this->belongsTo(self::class, 'merged_into_id');
    }

    /** Accepts "d.m.Y", "d.m.Y." and "Y-m-d". */
    public static function parseDate(string $value): ?string
    {
        $value = trim($value);

        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $value, $m)) {
            [$y, $mo, $d] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } elseif (preg_match('/^(\d{1,2})\.\s*(\d{1,2})\.\s*(\d{4})\.?$/', $value, $m)) {
            [$d, $mo, $y] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } else {
            return null;
        }

        return checkdate($mo, $d, $y) ? sprintf('%04d-%02d-%02d', $y, $mo, $d) : null;
    }
}
