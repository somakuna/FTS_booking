<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum AppointmentSource: string implements HasLabel
{
    case Online = 'online';
    case Phone = 'phone';
    case InPerson = 'in_person';

    public function getLabel(): string
    {
        return match ($this) {
            self::Online => 'Online',
            self::Phone => 'Telefon',
            self::InPerson => 'Osobno',
        };
    }
}
