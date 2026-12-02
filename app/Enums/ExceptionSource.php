<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum ExceptionSource: string implements HasLabel
{
    case Manual = 'manual';
    case Holiday = 'holiday';

    public function getLabel(): string
    {
        return match ($this) {
            self::Manual => 'Ručno',
            self::Holiday => 'Blagdan',
        };
    }
}
