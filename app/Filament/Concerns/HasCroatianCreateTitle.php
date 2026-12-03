<?php

namespace App\Filament\Concerns;

use App\Support\CroatianNoun;
use Illuminate\Contracts\Support\Htmlable;

/**
 * Create page title in the accusative ("Dodaj lokaciju"), like the create
 * button (AppServiceProvider). Filament's default is "Napravi :label".
 */
trait HasCroatianCreateTitle
{
    public function getTitle(): string|Htmlable
    {
        return filled(static::$title)
            ? static::$title
            : 'Dodaj '.CroatianNoun::accusative(static::getResource()::getModelLabel());
    }
}
