<?php

namespace App\Support;

/**
 * Link tokens (docs/05-javni-booking.md): only the SHA-256 hash is stored.
 */
final class Token
{
    /**
     * @return array{0: string, 1: string} [plain token for the link, hash for the DB]
     */
    public static function generate(): array
    {
        $plain = bin2hex(random_bytes(32));

        return [$plain, self::hash($plain)];
    }

    public static function hash(string $plain): string
    {
        return hash('sha256', $plain);
    }
}
