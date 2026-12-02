<?php

namespace App\Services\Patients;

use Normalizer;

/**
 * docs/07-pacijenti.md: trim, collapse spaces, lower case, strip diacritics
 * (đ → d, not "dj").
 */
final class NameNormalizer
{
    public static function normalize(?string $value): string
    {
        if ($value === null) {
            return '';
        }

        $value = mb_strtolower(trim(preg_replace('/\s+/u', ' ', $value) ?? ''), 'UTF-8');
        $value = strtr($value, ['đ' => 'd', 'ł' => 'l', 'ø' => 'o', 'ß' => 'ss', 'æ' => 'ae', 'œ' => 'oe']);

        $decomposed = Normalizer::normalize($value, Normalizer::FORM_D);

        return preg_replace('/\p{Mn}+/u', '', $decomposed === false ? $value : $decomposed) ?? $value;
    }

    /**
     * Words of a normalized name ("Horvat-Kovačić" → ["horvat", "kovacic"]).
     *
     * @return list<string>
     */
    public static function words(?string $value): array
    {
        return array_values(array_filter(preg_split('/[\s\-\']+/u', self::normalize($value)) ?: []));
    }
}
