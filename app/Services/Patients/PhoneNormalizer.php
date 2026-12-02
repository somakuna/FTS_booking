<?php

namespace App\Services\Patients;

/**
 * docs/07-pacijenti.md: digits only; 00385…/+385… → 385…; leading 0 → 385
 * (assumes a Croatian number).
 */
final class PhoneNormalizer
{
    public static function normalize(?string $value): string
    {
        $digits = preg_replace('/\D+/', '', (string) $value) ?? '';

        if ($digits === '') {
            return '';
        }

        if (str_starts_with($digits, '00')) {
            return substr($digits, 2);
        }

        if (str_starts_with($digits, '0')) {
            return '385'.substr($digits, 1);
        }

        return $digits;
    }
}
