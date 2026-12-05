<?php

namespace App\Support;

/**
 * Colours of staff, services and locations (#rrggbb). The forms accept only
 * this format; everything that puts a colour into inline CSS goes through
 * here, so a bad value never reaches a style attribute.
 */
final class HexColor
{
    public const PATTERN = '/^#[0-9a-fA-F]{6}$/';

    /** Emerald, the panel's primary colour and the DB default. */
    public const DEFAULT = '#059669';

    public static function isValid(?string $color): bool
    {
        return $color !== null && preg_match(self::PATTERN, $color) === 1;
    }

    public static function orDefault(?string $color, string $default = self::DEFAULT): string
    {
        return self::isValid($color) ? $color : $default;
    }
}
