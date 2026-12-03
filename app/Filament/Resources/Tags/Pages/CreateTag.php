<?php

namespace App\Filament\Resources\Tags\Pages;

use App\Filament\Concerns\HasCroatianCreateTitle;
use App\Filament\Resources\Tags\TagResource;
use Filament\Resources\Pages\CreateRecord;

class CreateTag extends CreateRecord
{
    use HasCroatianCreateTitle;

    protected static string $resource = TagResource::class;
}
