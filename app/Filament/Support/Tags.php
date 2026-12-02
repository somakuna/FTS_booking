<?php

namespace App\Filament\Support;

use App\Models\Tag;
use Filament\Forms\Components\TagsInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Support\Colors\Color;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Spatie\Tags\HasTags;

/**
 * Spatie tags in Filament forms, tables and infolists, coloured by the
 * tag's colour (docs/06-admin.md → Komentari i tagovi).
 */
final class Tags
{
    private const DEFAULT_COLOR = '#64748b';

    /**
     * Free input with suggestions. With $relationship the tags are loaded
     * from and saved to the record (resource forms); otherwise the state is
     * a plain list of names (action modals).
     */
    public static function input(string $type, bool $relationship = false): TagsInput
    {
        $input = TagsInput::make('tags')
            ->label('Tagovi')
            ->placeholder('Novi tag')
            ->tip('Slobodne oznake: upiši novu ili odaberi postojeću i potvrdi Enterom. Boja taga se postavlja u Postavke → Tagovi. Primjer: Hitno, Polifarmacija.')
            ->suggestions(fn () => Tag::getWithType($type)->pluck('name')->all());

        if (! $relationship) {
            return $input;
        }

        return $input
            ->loadStateFromRelationshipsUsing(fn (TagsInput $component, ?Model $record) => $component->state(
                $record ? self::names($record, $type) : [],
            ))
            ->saveRelationshipsUsing(fn (?Model $record, ?array $state) => $record?->syncTagsWithType($state ?? [], $type))
            ->dehydrated(false);
    }

    public static function column(string $type): TextColumn
    {
        return TextColumn::make('tags')
            ->label('Tagovi')
            ->badge()
            ->state(fn (Model $record) => self::names($record, $type))
            ->color(fn (string $state) => self::color($state, $type));
    }

    public static function entry(string $type): TextEntry
    {
        return TextEntry::make('tags')
            ->label('Tagovi')
            ->badge()
            ->state(fn (Model $record) => self::names($record, $type))
            ->color(fn (string $state) => self::color($state, $type))
            ->placeholder('—');
    }

    public static function filter(string $type): SelectFilter
    {
        return SelectFilter::make('tags')
            ->label('Tagovi')
            ->multiple()
            ->options(fn () => Tag::getWithType($type)->mapWithKeys(fn (Tag $tag) => [$tag->id => $tag->name])->all())
            ->query(fn (Builder $query, array $data) => $query->when(
                filled($data['values'] ?? null),
                fn (Builder $q) => $q->withAnyTags(Tag::query()->whereKey($data['values'])->get(), $type),
            ));
    }

    /**
     * @return list<string>
     */
    public static function names(Model $record, string $type): array
    {
        /** @var Model&HasTags $record */
        return $record->tags
            ->filter(fn (Tag $tag) => $tag->type === $type)
            ->pluck('name')
            ->values()
            ->all();
    }

    /**
     * @return array<int|string, string>
     */
    public static function color(string $name, string $type): array
    {
        return Color::hex(self::colors($type)[$name] ?? self::DEFAULT_COLOR);
    }

    /**
     * @return array<string, ?string> name => colour, once per request
     */
    private static function colors(string $type): array
    {
        return once(fn () => Tag::getWithType($type)->mapWithKeys(fn (Tag $tag) => [$tag->name => $tag->color])->all());
    }
}
