<?php

namespace App\Filament\RelationManagers;

use App\Actions\Comments\NotifyMentions;
use App\Models\Comment;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;

/**
 * Internal comments on appointments and patients, shown as a chat (oldest
 * on top, newest at the bottom, input below — docs/06-admin.md → Komentari).
 * Everybody can read and write; only the author edits or deletes. Tagged
 * staff get a notification (NotifyMentions).
 *
 * @property-read Schema $composerForm
 */
class CommentsRelationManager extends RelationManager
{
    protected static string $relationship = 'comments';

    protected static ?string $title = 'Komentari';

    protected static ?string $modelLabel = 'komentar';

    protected static ?string $pluralModelLabel = 'komentari';

    /** Newest shown; older ones are rare enough not to need paging. */
    public const SHOWN = 200;

    /** @var array<string, mixed>|null */
    public ?array $composer = [];

    public function mount(): void
    {
        $this->composerForm->fill();
    }

    public function isReadOnly(): bool
    {
        return false;
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            View::make('filament.comments.thread'),
            Form::make([EmbeddedSchema::make('composerForm')])
                ->id('comment-composer')
                ->livewireSubmitHandler('send')
                ->footer([
                    Actions::make([
                        Action::make('send')
                            ->label('Pošalji')
                            ->icon(Heroicon::OutlinedPaperAirplane)
                            ->submit('send'),
                    ]),
                ]),
        ]);
    }

    public function composerForm(Schema $schema): Schema
    {
        return $schema
            ->statePath('composer')
            ->components([
                Grid::make(['default' => 1, 'lg' => 3])->schema([
                    Textarea::make('body')
                        ->tip('Interna bilješka, vidi je samo osoblje; šifrirana je. Ctrl+Enter šalje. Primjer: Pacijent preferira jutarnje termine.')
                        ->label('Novi komentar')
                        ->placeholder('Napišite komentar…')
                        ->required()
                        ->rows(2)
                        ->autosize()
                        ->maxLength(5000)
                        ->extraInputAttributes(['wire:keydown.ctrl.enter' => 'send'])
                        ->columnSpan(['lg' => 2]),
                    self::mentionsField(),
                ]),
            ]);
    }

    private static function mentionsField(): Select
    {
        return Select::make('mentions')
            ->tip('Odabrani djelatnici dobiju obavijest (zvonce gore desno) s linkom na ovaj komentar. Primjer: Ana, kad treba nazvati pacijenta.')
            ->label('Obavijesti osoblje')
            ->placeholder('Nikoga')
            ->multiple()
            ->options(fn () => User::query()->where('is_active', true)->whereKeyNot(auth()->id())->orderBy('name')->pluck('name', 'id'))
            ->searchable();
    }

    public function send(NotifyMentions $notifyMentions): void
    {
        $state = $this->composerForm->getState();

        /** @var Comment $comment */
        $comment = $this->getOwnerRecord()->comments()->create(['body' => trim($state['body'])]);
        $notifyMentions($comment, $state['mentions'] ?? []);

        $this->composerForm->fill();
        unset($this->comments);
    }

    /**
     * Oldest first (chat order).
     *
     * @return Collection<int, Comment>
     */
    #[Computed]
    public function comments(): Collection
    {
        return $this->getOwnerRecord()->comments()
            ->with(['author', 'mentions'])
            ->latest('id')
            ->limit(self::SHOWN)
            ->get()
            ->reverse()
            ->values();
    }

    public function editCommentAction(): Action
    {
        return Action::make('editComment')
            ->label('Uredi')
            ->icon(Heroicon::OutlinedPencilSquare)
            ->iconButton()
            ->size('sm')
            ->color('gray')
            ->modalHeading('Uredi komentar')
            ->fillForm(fn (array $arguments) => [
                'body' => $this->ownComment($arguments)->body,
                'mentions' => $this->ownComment($arguments)->mentions->modelKeys(),
            ])
            ->schema([
                Textarea::make('body')
                    ->tip('Interna bilješka, vidi je samo osoblje; šifrirana je. Primjer: Pacijent preferira jutarnje termine.')
                    ->label('Komentar')
                    ->required()
                    ->rows(4)
                    ->maxLength(5000),
                self::mentionsField(),
            ])
            ->action(function (array $data, array $arguments, NotifyMentions $notifyMentions) {
                $comment = $this->ownComment($arguments);
                $comment->update(['body' => trim($data['body'])]);
                $notifyMentions($comment, $data['mentions'] ?? []);
                unset($this->comments);
            });
    }

    public function deleteCommentAction(): Action
    {
        return Action::make('deleteComment')
            ->label('Obriši')
            ->icon(Heroicon::OutlinedTrash)
            ->iconButton()
            ->size('sm')
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading('Obrisati komentar?')
            ->action(function (array $arguments) {
                $this->ownComment($arguments)->delete();
                unset($this->comments);
            });
    }

    /**
     * Only the author edits or deletes (authorship, not a permission).
     *
     * @param  array<string, mixed>  $arguments
     */
    private function ownComment(array $arguments): Comment
    {
        /** @var Comment $comment */
        $comment = $this->getOwnerRecord()->comments()->with('mentions')->findOrFail($arguments['comment'] ?? 0);

        abort_unless($comment->isEditableBy(auth()->user()), 403);

        return $comment;
    }

    /**
     * Not shown (content() replaces it); kept because a relation manager needs a table.
     */
    public function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('body')]);
    }
}
