<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use Filament\Resources\Pages\EditRecord;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    protected function mutateFormDataBeforeSave(array $data): array
    {
        // A disabled toggle is not submitted; never let users deactivate themselves.
        if ($this->getRecord()->is(auth()->user())) {
            $data['is_active'] = true;
        }

        return $data;
    }
}
