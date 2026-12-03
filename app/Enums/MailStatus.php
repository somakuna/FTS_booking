<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum MailStatus: string implements HasColor, HasLabel
{
    case Queued = 'queued';
    case Sent = 'sent';
    case Failed = 'failed';
    /** No active template, or the recipient has no address. */
    case Skipped = 'skipped';

    public function getLabel(): string
    {
        return match ($this) {
            self::Queued => 'U redu za slanje',
            self::Sent => 'Poslan',
            self::Failed => 'Neuspjeh',
            self::Skipped => 'Preskočen',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Queued => 'info',
            self::Sent => 'success',
            self::Failed => 'danger',
            self::Skipped => 'gray',
        };
    }
}
