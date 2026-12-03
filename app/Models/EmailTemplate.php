<?php

namespace App\Models;

use App\Enums\MailEvent;
use App\Enums\MailRecipient;
use App\Models\Concerns\LogsChanges;
use Database\Factories\EmailTemplateFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Mail template (docs/08-emailovi.md). Markdown with {variables}, rendered
 * only by App\Services\Mail\TemplateRenderer — never as Blade.
 *
 * @property MailEvent $event
 * @property MailRecipient $recipient
 */
class EmailTemplate extends Model
{
    /** @use HasFactory<EmailTemplateFactory> */
    use HasFactory, LogsChanges, SoftDeletes;

    protected $fillable = ['name', 'event', 'recipient', 'subject', 'body_markdown', 'is_active', 'offset_minutes', 'location_id', 'service_id'];

    protected $attributes = [
        'is_active' => true,
    ];

    protected static function booted(): void
    {
        // The recipient follows from the event.
        static::saving(function (EmailTemplate $template) {
            $template->recipient = $template->event->recipient();
        });
    }

    protected function casts(): array
    {
        return [
            'event' => MailEvent::class,
            'recipient' => MailRecipient::class,
            'is_active' => 'boolean',
            'offset_minutes' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Location, $this>
     */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    /**
     * @return BelongsTo<Service, $this>
     */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }
}
