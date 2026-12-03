<?php

namespace App\Filament\RelationManagers;

use App\Filament\Resources\MailLogs\MailLogResource;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Table;

/**
 * "Poslani mailovi" on patients and appointments (read only).
 */
class MailLogsRelationManager extends RelationManager
{
    protected static string $relationship = 'mailLogs';

    protected static ?string $title = 'Poslani mailovi';

    protected static ?string $modelLabel = 'poslani mail';

    protected static ?string $pluralModelLabel = 'poslani mailovi';

    public function table(Table $table): Table
    {
        return MailLogResource::baseTable($table)
            ->columns(MailLogResource::columns())
            ->paginated([10, 25]);
    }
}
