<?php

namespace App\Services\CipherSweet;

use App\Services\Patients\PhoneNormalizer;
use ParagonIE\CipherSweet\Contract\TransformationInterface;
use SensitiveParameter;

final class NormalizePhone implements TransformationInterface
{
    public function __invoke(#[SensitiveParameter] mixed $input): string
    {
        return PhoneNormalizer::normalize(is_scalar($input) ? (string) $input : null);
    }
}
