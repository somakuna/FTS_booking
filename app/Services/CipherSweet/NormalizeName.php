<?php

namespace App\Services\CipherSweet;

use App\Services\Patients\NameNormalizer;
use ParagonIE\CipherSweet\Contract\TransformationInterface;
use SensitiveParameter;

final class NormalizeName implements TransformationInterface
{
    public function __invoke(#[SensitiveParameter] mixed $input): string
    {
        return NameNormalizer::normalize(is_scalar($input) ? (string) $input : null);
    }
}
