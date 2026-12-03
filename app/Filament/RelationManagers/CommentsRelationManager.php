<?php

namespace App\Filament\RelationManagers;

use App\Actions\Comments\NotifyMentions;
use App\Models\Comment;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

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
            Select::make('mentions')
                ->tip('Odabrani djelatnici dobiju obavijest (zvonce gore desno) s linkom na ovaj komentar. Primjer: Ana, kad treba nazvati pacijenta.')
                ->label('Obavijesti osoblje')
                ->multiple()
                ->relationship('mentions', 'name', fn (Builder $query) => $query->where('is_active', true)->whereKeyNot(auth()->id())->orderBy('name'))
                ->preload()
                ->saveRelationshipsUsing(fn (Comment $record, ?array $state) => app(NotifyMentions::class)($record, $state ?? [])),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with(['author', 'mentions']))
            ->columns([
                TextColumn::make('body')
                    ->label('Komentar')
                    ->wrap(),
                TextColumn::make('author.name')
                    ->label('Autor'),
                TextColumn::make('mentions.name')
                    ->label('Obaviješteni')
                    ->badge()
                    ->color('gray')
                    ->placeholder('—'),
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
