<?php

namespace App\Listeners;

use App\Enums\MailStatus;
use App\Mail\TemplateMail;
use App\Models\MailLog;
use Illuminate\Mail\Events\MessageSent;

/**
 * queued → sent in the mail log (docs/08-emailovi.md → Slanje).
 */
class MarkMailSent
{
    public function handle(MessageSent $event): void
    {
        $id = $event->message->getHeaders()->get(TemplateMail::LOG_HEADER)?->getBodyAsString();

        if (! $id) {
            return;
        }

        MailLog::query()->whereKey((int) $id)->update([
            'status' => MailStatus::Sent->value,
            'error' => null,
            'sent_at' => now(),
        ]);
    }
}
