<?php

namespace App\Exceptions;

use App\Enums\Actor;
use App\Enums\AppointmentStatus;
use RuntimeException;

class InvalidStatusTransition extends RuntimeException
{
    public static function make(AppointmentStatus $from, AppointmentStatus $to, Actor $actor, string $why = ''): self
    {
        return new self(trim("Transition {$from->value} → {$to->value} by {$actor->value} is not allowed. {$why}"));
    }
}
