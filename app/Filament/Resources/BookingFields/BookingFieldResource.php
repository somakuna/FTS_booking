<?php

namespace App\Filament\Resources\BookingFields;

use App\Enums\FieldType;
use App\Filament\Resources\BookingFields\Pages\CreateBookingField;
use App\Filament\Resources\BookingFields\Pages\EditBookingField;
use App\Filament\Resources\BookingFields\Pages\ListBookingFields;
use App\Models\BookingField;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use UnitEnum;

/**
 * Extra questions on the booking form (docs/03-model-podataka.md →
 * booking_fields). Appointments keep a copy of question and answer, so
 * editing or deleting a field never changes past appointments.
 */
class BookingFieldResource extends Resource
{
    protected static ?string $model = BookingField::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleBottomCenterText;

    protected static string|UnitEnum|null $navigationGroup = 'Postavke';

    protected static ?int $navigationSort = 90;

    protected static ?string $modelLabel = 'dodatno polje';

    protected static ?string $pluralModelLabel = 'dodatna polja';

    protected static ?string $navigationLabel = 'Dodatna polja';

    protected static ?string $slug = 'dodatna-polja';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Grid::make(2)->schema([
                TextInput::make('label')
                    ->label('Pitanje')
                    ->tip('Tekst pitanja na formi za naručivanje. Primjer: Koliko lijekova trenutno uzimate?')
                    ->required()
                    ->maxLength(255),
                Select::make('type')
                    ->label('Vrsta odgovora')
                    ->tip('Kako pacijent odgovara. Primjer: "Jedan od ponuđenih" za da / ne / ne znam.')
                    ->options(FieldType::class)
                    ->required()
                    ->live(),
                TextInput::make('help_text')
                    ->label('Pomoćni tekst')
                    ->tip('Kratko objašnjenje ispod pitanja. Primjer: Uključite i biljne pripravke.')
                    ->maxLength(255)
                    ->columnSpanFull(),
                TagsInput::make('options')
                    ->label('Ponuđeni odgovori')
                    ->tip('Upiši odgovor i potvrdi Enterom. Primjer: 1–4, 5–9, 10 ili više.')
                    ->required()
                    ->visible(fn (Get $get) => self::type($get('type'))?->hasOptions() ?? false)
                    ->columnSpanFull(),
            ]),
            Grid::make(4)->schema([
                Toggle::make('is_required')
                    ->label('Obavezno')
                    ->tip('Pacijent mora odgovoriti na javnoj formi; osoblje u adminu ne mora. Primjer: privola za obradu podataka.')
                    ->inline(false),
                Toggle::make('applies_to_all_services')
                    ->label('Za sve usluge')
                    ->tip('Isključi da pitanje vrijedi samo za odabrane usluge. Primjer: samo za Prvi pregled.')
                    ->default(true)
                    ->live()
                    ->inline(false),
                Toggle::make('is_active')
                    ->label('Aktivno')
                    ->tip('Neaktivno pitanje se više ne postavlja; stari odgovori ostaju u terminima.')
                    ->default(true)
                    ->inline(false),
                TextInput::make('sort')
                    ->label('Redoslijed')
                    ->tip('Manji broj je ranije na formi. Primjer: 0 za prvo pitanje.')
                    ->integer()
                    ->default(0),
            ]),
            CheckboxList::make('services')
                ->label('Usluge')
                ->tip('Usluge za koje se pitanje postavlja. Primjer: Prvi pregled.')
                ->relationship('services', 'name')
                ->columns(3)
                ->required()
                ->visible(fn (Get $get) => ! $get('applies_to_all_services')),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort')
            ->reorderable('sort')
            ->modifyQueryUsing(fn (Builder $query) => $query->with('services'))
            ->columns([
                TextColumn::make('label')->label('Pitanje')->wrap(),
                TextColumn::make('type')->label('Vrsta')->badge(),
                TextColumn::make('services.name')
                    ->label('Usluge')
                    ->badge()
                    ->placeholder('Sve usluge'),
                IconColumn::make('is_required')->label('Obavezno')->boolean(),
                IconColumn::make('is_active')->label('Aktivno')->boolean(),
            ])
            ->filters([TrashedFilter::make()])
            ->recordActions([EditAction::make()])
            ->toolbarActions([
                BulkActionGroup::make([DeleteBulkAction::make(), RestoreBulkAction::make()]),
            ]);
    }

    private static function type(mixed $state): ?FieldType
    {
        return $state instanceof FieldType ? $state : FieldType::tryFrom((string) $state);
    }

    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return parent::getRecordRouteBindingEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListBookingFields::route('/'),
            'create' => CreateBookingField::route('/create'),
            'edit' => EditBookingField::route('/{record}/edit'),
        ];
    }
}
