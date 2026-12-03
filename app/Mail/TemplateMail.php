<?php

namespace App\Mail;

use App\Enums\MailStatus;
use App\Models\MailLog;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Attachment;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Str;
use Throwable;

/**
 * A rendered template on its way out (docs/08-emailovi.md → Slanje).
 * Queued and encrypted in the queue table (the body has patient data);
 * 3 tries with 1/5/15 min backoff. The mail log row follows the result.
 */
class TemplateMail extends Mailable implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable, SerializesModels;

    public int $tries = 3;

    public const LOG_HEADER = 'X-Mail-Log-Id';

    public function __construct(
        public int $mailLogId,
        public string $mailSubject,
        public string $htmlBody,
        public string $textBody,
        public ?string $ics = null,
    ) {
        // Wait for the transaction that created the appointment.
        $this->afterCommit();
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [60, 300, 900];
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->mailSubject);
    }

    public function headers(): Headers
    {
        return new Headers(text: [self::LOG_HEADER => (string) $this->mailLogId]);
    }

    public function content(): Content
    {
        return new Content(
            htmlString: $this->htmlBody,
            text: 'mail.text',
            with: ['text' => $this->textBody],
        );
    }

    /**
     * @return list<Attachment>
     */
    public function attachments(): array
    {
        if (! $this->ics) {
            return [];
        }

        $ics = $this->ics;

        return [Attachment::fromData(fn () => $ics, 'termin.ics')->withMime('text/calendar; charset=UTF-8; method=PUBLISH')];
    }

    public function failed(Throwable $e): void
    {
        MailLog::query()->whereKey($this->mailLogId)->update([
            'status' => MailStatus::Failed->value,
            // Class and a short message only: transport errors may quote addresses.
            'error' => Str::limit(class_basename($e).': '.preg_replace('/\S+@\S+/', '[email]', $e->getMessage()), 500),
        ]);
    }
}
