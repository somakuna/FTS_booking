<?php

namespace App\Models;

use Database\Factories\PatientFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Patient. PII columns are CipherSweet-encrypted (docs/07-pacijenti.md).
 *
 * Faza 2 stub: only the non-PII part exists so appointments can reference
 * patients. Encryption, search and the audit log come in Faza 3 — until then
 * nothing may write PII columns.
 */
class Patient extends Model
{
    /** @use HasFactory<PatientFactory> */
    use HasFactory, SoftDeletes;

    protected $guarded = ['id', 'first_name', 'last_name', 'email', 'phone', 'date_of_birth'];

    protected function casts(): array
    {
        return [
            'privacy_consent_at' => 'immutable_datetime',
            'last_activity_at' => 'immutable_datetime',
            'anonymized_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return HasMany<Appointment, $this>
     */
    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }
}
