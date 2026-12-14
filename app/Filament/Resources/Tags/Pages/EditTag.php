<?php

namespace App\Filament\Resources\Tags\Pages;

use App\Filament\Resources\Tags\TagResource;
use App\Models\Tag;
use Filament\Actions\DeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Resources\Pages\EditRecord;

class EditTag extends EditRecord
{
    protected static string $resource = TagResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->modalDescription(fn (Tag $record) => $record->usageCount() > 0
                    ? 'Tag nestaje s '.$record->usageCount().' zapisa. Može se vratiti (filtar "Obrisani zapisi").'
                    : 'Tag se ne koristi nigdje.'),
            RestoreAction::make(),
        ];
    }
}
