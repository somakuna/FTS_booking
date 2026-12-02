<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum FieldType: string implements HasLabel
{
    case Checkbox = 'checkbox';
    case Text = 'text';
    case Textarea = 'textarea';
    case Select = 'select';
    case Radio = 'radio';
    case Date = 'date';

    public function getLabel(): string
    {
        return match ($this) {
            self::Checkbox => 'Kućica (da/ne)',
            self::Text => 'Kratki tekst',
            self::Textarea => 'Duži tekst',
            self::Select => 'Padajući izbor',
            self::Radio => 'Jedan od ponuđenih',
            self::Date => 'Datum',
        };
    }

    public function hasOptions(): bool
    {
        return $this === self::Select || $this === self::Radio;
    }
}
