<?php

namespace App\Services\CipherSweet;

use ParagonIE\CipherSweet\Contract\TransformationInterface;
use SensitiveParameter;

final class NormalizeEmail implements TransformationInterface
{
    public function __invoke(#[SensitiveParameter] mixed $input): string
    {
        return mb_strtolower(trim(is_scalar($input) ? (string) $input : ''), 'UTF-8');
    }
}
