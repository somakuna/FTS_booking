<?php

namespace App\Filament\Support;

use App\Models\Location;
use App\Support\HexColor;
use Filament\Support\Colors\Color;

/**
 * Location shown as a badge in the location's own colour (lists, agenda,
 * appointment details; user request 04.12.2026.). Same colour as in the
 * calendar legend.
 */
final class LocationBadge
{
    /**
     * @return array<int, string>|string Filament palette, or "gray"
     */
    public static function color(?Location $location): array|string
    {
        $hex = $location?->color;

        return HexColor::isValid($hex) ? Color::hex($hex) : 'gray';
    }
}
