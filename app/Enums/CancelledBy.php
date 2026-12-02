<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum CancelledBy: string implements HasLabel
{
    case Patient = 'patient';
    case Clinic = 'clinic';

    public function getLabel(): string
    {
        return match ($this) {
            self::Patient => 'Pacijent',
            self::Clinic => 'Ustanova',
        };
    }
}
