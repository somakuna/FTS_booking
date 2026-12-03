<?php

namespace App\Support;

/**
 * Croatian cases of the admin model labels (Filament builds "Dodaj :label"
 * from the nominative). Used for "Dodaj …" (accusative) and the empty table
 * heading "Nema …" (genitive plural). Labels with a record name use a colon
 * instead ("Uredi: Centar", lang/vendor), since names can't be declined.
 * Every resource / relation manager label must be listed here (test).
 */
final class CroatianNoun
{
    /** Singular nominative => accusative. */
    public const ACCUSATIVE = [
        'termin' => 'termin',
        'pacijent' => 'pacijenta',
        'korisnik' => 'korisnika',
        'lokacija' => 'lokaciju',
        'usluga' => 'uslugu',
        'iznimka' => 'iznimku',
        'tag' => 'tag',
        'komentar' => 'komentar',
        'dodatno polje' => 'dodatno polje',
        'predložak maila' => 'predložak maila',
        'radno vrijeme' => 'radno vrijeme',
        'poslani mail' => 'poslani mail',
    ];

    /** Plural nominative => genitive plural. */
    public const GENITIVE_PLURAL = [
        'termini' => 'termina',
        'pacijenti' => 'pacijenata',
        'osoblje' => 'osoblja',
        'lokacije' => 'lokacija',
        'usluge' => 'usluga',
        'neradni dani i iznimke' => 'neradnih dana ni iznimaka',
        'tagovi' => 'tagova',
        'komentari' => 'komentara',
        'dodatna polja' => 'dodatnih polja',
        'predlošci mailova' => 'predložaka mailova',
        'raspored' => 'rasporeda',
        'mail log' => 'poslanih mailova',
        'poslani mailovi' => 'poslanih mailova',
    ];

    public static function accusative(string $nominative): string
    {
        return self::ACCUSATIVE[mb_strtolower($nominative)] ?? $nominative;
    }

    public static function genitivePlural(string $nominative): ?string
    {
        return self::GENITIVE_PLURAL[mb_strtolower($nominative)] ?? null;
    }
}
