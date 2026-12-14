<?php

namespace App\Models;

use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Spatie\Tags\Tag as SpatieTag;

/**
 * Tags with a colour. Types: `appointment` and `patient`
 * (docs/03-model-podataka.md → Tagovi). A deleted tag disappears from
 * records, suggestions and filters; typing the same name again makes a new
 * tag (user request 14.12.2026.).
 */
class Tag extends SpatieTag
{
    use SoftDeletes;

    public const TYPE_APPOINTMENT = 'appointment';

    public const TYPE_PATIENT = 'patient';

    /** Records (appointments or patients) carrying this tag. */
    public function usageCount(): int
    {
        return DB::table('taggables')->where('tag_id', $this->getKey())->count();
    }
}
