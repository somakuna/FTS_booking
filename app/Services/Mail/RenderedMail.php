<?php

namespace App\Services\Mail;

final readonly class RenderedMail
{
    /**
     * @param  list<string>  $unknownVariables  names used in the template that do not exist
     */
    public function __construct(
        public string $subject,
        public string $html,
        public string $text,
        public array $unknownVariables = [],
    ) {}
}
