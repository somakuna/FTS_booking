<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum MailRecipient: string implements HasLabel
{
    case Patient = 'patient';
    case Staff = 'staff';

    public function getLabel(): string
    {
        return match ($this) {
            self::Patient => 'Pacijent',
            self::Staff => 'Djelatnik',
        };
    }
}
