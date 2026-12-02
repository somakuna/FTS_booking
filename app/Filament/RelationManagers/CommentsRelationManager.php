<?php

namespace App\Filament\RelationManagers;

use App\Models\Comment;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Internal comments on appointments and patients. Everybody can read and
 * add; only the author edits or deletes (docs/06-admin.md).
 */
class CommentsRelationManager extends RelationManager
{
    protected static string $relationship = 'comments';

    protected static ?string $title = 'Komentari';

    protected static ?string $modelLabel = 'komentar';

    protected static ?string $pluralModelLabel = 'komentari';

    public function isReadOnly(): bool
    {
        return false;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Textarea::make('body')
                ->tip('Interna bilješka, vidi je samo osoblje; šifrirana je. Primjer: Pacijent preferira jutarnje termine.')
                ->label('Komentar')
                ->required()
                ->rows(4)
                ->maxLength(5000),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with('author'))
            ->columns([
                TextColumn::make('body')
                    ->label('Komentar')
                    ->wrap(),
                TextColumn::make('author.name')
                    ->label('Autor'),
                TextColumn::make('created_at')
                    ->label('Vrijeme')
                    ->dateTime()
                    ->sortable(),
            ])
            ->headerActions([
                CreateAction::make()->label('Novi komentar'),
            ])
            ->recordActions([
                EditAction::make()->visible(fn (Comment $record) => $record->isEditableBy(auth()->user())),
                DeleteAction::make()->visible(fn (Comment $record) => $record->isEditableBy(auth()->user())),
            ])
            ->paginated([10, 25]);
    }
}
