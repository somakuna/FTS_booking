<?php

namespace App\Models;

use App\Enums\MailEvent;
use App\Enums\MailStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One mail (docs/08-emailovi.md → Slanje). The recipient address is
 * encrypted; the subject has no patient data by design.
 *
 * @property MailEvent $event
 * @property MailStatus $status
 */
class MailLog extends Model
{
    protected $fillable = ['appointment_id', 'patient_id', 'user_id', 'email_template_id', 'event', 'recipient_email', 'subject', 'status', 'error', 'sent_at'];

    protected function casts(): array
    {
        return [
            'event' => MailEvent::class,
            'status' => MailStatus::class,
            'recipient_email' => 'encrypted',
            'sent_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Appointment, $this>
     */
    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class)->withTrashed();
    }

    /**
     * @return BelongsTo<Patient, $this>
     */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class)->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    /**
     * @return BelongsTo<EmailTemplate, $this>
     */
    public function template(): BelongsTo
    {
        return $this->belongsTo(EmailTemplate::class, 'email_template_id')->withTrashed();
    }
}
