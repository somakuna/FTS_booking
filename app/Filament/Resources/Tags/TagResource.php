<?php

namespace App\Filament\Resources\Tags;

use App\Filament\Resources\Tags\Pages\CreateTag;
use App\Filament\Resources\Tags\Pages\EditTag;
use App\Filament\Resources\Tags\Pages\ListTags;
use App\Models\Tag;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ColorColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use UnitEnum;

/**
 * Tag names and colours (docs/06-admin.md → Komentari i tagovi). Tags are
 * created by typing them on appointments and patients; here they get a
 * colour or a new name, or are deleted (soft delete, user request
 * 14.12.2026.). "Vrijedi za" changes only while no record carries the tag.
 */
class TagResource extends Resource
{
    protected static ?string $model = Tag::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;

    protected static string|UnitEnum|null $navigationGroup = 'Postavke';

    protected static ?int $navigationSort = 80;

    protected static ?string $modelLabel = 'tag';

    protected static ?string $pluralModelLabel = 'tagovi';

    protected static ?string $slug = 'tagovi';

    /** @return array<string, string> */
    public static function types(): array
    {
        return [Tag::TYPE_APPOINTMENT => 'Termini', Tag::TYPE_PATIENT => 'Pacijenti'];
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            TextInput::make('name')
                ->label('Naziv')
                ->tip('Kratka oznaka; promjena naziva vrijedi za sve označene termine ili pacijente. Primjer: Hitno.')
                // The name is translatable JSON; edit the current locale's text.
                ->formatStateUsing(fn (mixed $state, ?Tag $record) => $record?->name ?? $state)
                ->required()
                ->maxLength(100),
            Select::make('type')
                ->label('Vrijedi za')
                ->tip('Tagovi termina i tagovi pacijenata su odvojeni popisi. Primjer: "Polifarmacija" za pacijente.')
                ->options(self::types())
                ->required()
                ->disabled(fn (?Tag $record) => $record !== null && $record->usageCount() > 0)
                ->helperText(fn (?Tag $record) => $record !== null && $record->usageCount() > 0
                    ? 'Tag je na zapisima ('.$record->usageCount().'); za drugu vrstu obriši ga i dodaj novi.'
                    : null),
            ColorPicker::make('color')
                ->label('Boja')
                ->tip('Boja oznake u tablicama i kalendaru. Primjer: crvena za Hitno.')
                ->default('#64748b'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('order_column')
            ->columns([
                ColorColumn::make('color')->label(''),
                TextColumn::make('name')->label('Naziv'),
                TextColumn::make('type')
                    ->label('Vrijedi za')
                    ->badge()
                    ->formatStateUsing(fn (?string $state) => self::types()[$state] ?? $state),
            ])
            ->filters([
                SelectFilter::make('type')->label('Vrijedi za')->options(self::types()),
                TrashedFilter::make(),
            ])
            ->recordActions([EditAction::make()])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                    RestoreBulkAction::make(),
                ]),
            ]);
    }

    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return parent::getRecordRouteBindingEloquentQuery()
            ->withoutGlobalScopes([SoftDeletingScope::class]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTags::route('/'),
            'create' => CreateTag::route('/create'),
            'edit' => EditTag::route('/{record}/edit'),
        ];
    }
}
