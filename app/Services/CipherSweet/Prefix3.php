<?php

namespace App\Services\CipherSweet;

use ParagonIE\CipherSweet\Contract\TransformationInterface;
use SensitiveParameter;

/**
 * First three characters (after NormalizeName): enables prefix search
 * without "contains" (docs/13-odluke.md #4).
 */
final class Prefix3 implements TransformationInterface
{
    public function __invoke(#[SensitiveParameter] mixed $input): string
    {
        return mb_substr(is_scalar($input) ? (string) $input : '', 0, 3, 'UTF-8');
    }
}
