<?php

namespace App\Models;

use Spatie\Tags\Tag as SpatieTag;

/**
 * Tags with a colour. Types: `appointment` and `patient`
 * (docs/03-model-podataka.md → Tagovi).
 */
class Tag extends SpatieTag
{
    public const TYPE_APPOINTMENT = 'appointment';

    public const TYPE_PATIENT = 'patient';
}
