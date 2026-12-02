<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum ExceptionType: string implements HasColor, HasLabel
{
    case Closed = 'closed';
    case ExtraOpen = 'extra_open';

    public function getLabel(): string
    {
        return match ($this) {
            self::Closed => 'Zatvoreno',
            self::ExtraOpen => 'Dodatno radno vrijeme',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Closed => 'danger',
            self::ExtraOpen => 'success',
        };
    }
}
