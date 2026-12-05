<?php

namespace App\Filament\Concerns;

use App\Filament\RelationManagers\CommentsRelationManager;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Livewire;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

/**
 * Comments always open under the record's details, not one tab among
 * the relation managers: they are the main channel between staff (user
 * request 05.12.2026.; docs/06-admin.md → Komentari). The resource must
 * NOT list CommentsRelationManager in getRelations() as well.
 */
trait ShowsComments
{
    public function content(Schema $schema): Schema
    {
        return $schema->components([
            $this->hasInfolist() ? $this->getInfolistContentComponent() : $this->getFormContentComponent(),
            $this->commentsSection(),
            $this->getRelationManagersContentComponent(),
        ]);
    }

    protected function commentsSection(): Component
    {
        return Section::make('Komentari')
            ->icon(Heroicon::OutlinedChatBubbleLeftRight)
            ->schema([
                Livewire::make(CommentsRelationManager::class, $this->getRelationManagerLivewireData())
                    ->key('comments'),
            ]);
    }
}
