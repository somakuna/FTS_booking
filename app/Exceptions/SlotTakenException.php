<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * The slot is no longer free (or outside policy). Public UI offers other
 * slots; staff may retry with force (outside_policy = 1).
 */
class SlotTakenException extends RuntimeException
{
    public function __construct(string $message = 'Termin više nije slobodan.')
    {
        parent::__construct($message);
    }
}
