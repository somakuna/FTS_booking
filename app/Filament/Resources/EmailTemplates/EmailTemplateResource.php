<?php

namespace App\Filament\Resources\EmailTemplates;

use App\Enums\MailEvent;
use App\Filament\Resources\EmailTemplates\Pages\CreateEmailTemplate;
use App\Filament\Resources\EmailTemplates\Pages\EditEmailTemplate;
use App\Filament\Resources\EmailTemplates\Pages\ListEmailTemplates;
use App\Models\Appointment;
use App\Models\EmailTemplate;
use App\Models\Location;
use App\Models\Patient;
use App\Models\Service;
use App\Models\User;
use App\Services\Mail\TemplateRenderer;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Forms\Components\MarkdownEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\HtmlString;
use UnitEnum;

/**
 * Mail templates (docs/08-emailovi.md → Admin): editor with the variable
 * list, live preview on the latest (or a sample) appointment, test mail.
 */
class EmailTemplateResource extends Resource
{
    protected static ?string $model = EmailTemplate::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedEnvelope;

    protected static string|UnitEnum|null $navigationGroup = 'Postavke';

    protected static ?int $navigationSort = 70;

    protected static ?string $modelLabel = 'predložak maila';

    protected static ?string $pluralModelLabel = 'predlošci mailova';

    protected static ?string $navigationLabel = 'Predlošci mailova';

    protected static ?string $slug = 'predlosci-mailova';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Grid::make(3)->schema([
                TextInput::make('name')
                    ->label('Naziv')
                    ->tip('Interni naziv, pacijent ga ne vidi. Primjer: Podsjetnik 48 h za Centar.')
                    ->required()
                    ->maxLength(255),
                Select::make('event')
                    ->label('Kada se šalje')
                    ->tip('Događaj koji šalje ovaj mail. Primatelj (pacijent ili djelatnik) slijedi iz događaja. Primjer: Podsjetnik.')
                    ->options(MailEvent::class)
                    ->required()
                    ->live(),
                TextInput::make('offset_minutes')
                    ->label('Koliko sati prije termina')
                    ->tip('Samo za podsjetnike: svaki aktivni podsjetnik šalje se jednom. Primjer: 48 = dva dana prije.')
                    ->numeric()
                    ->minValue(1)
                    ->maxValue(24 * 30)
                    ->suffix('h')
                    ->formatStateUsing(fn ($state) => $state ? round($state / 60, 2) : null)
                    ->dehydrateStateUsing(fn ($state) => filled($state) ? (int) round((float) $state * 60) : null)
                    ->required(fn (Get $get) => self::event($get) === MailEvent::Reminder)
                    ->visible(fn (Get $get) => self::event($get) === MailEvent::Reminder),
            ]),
            Grid::make(3)->schema([
                Select::make('service_id')
                    ->label('Samo za uslugu')
                    ->tip('Prazno = sve usluge. Predložak za određenu uslugu ima prednost pred općim. Primjer: posebne upute za Prvi pregled.')
                    ->options(fn () => Service::query()->orderBy('sort')->pluck('name', 'id'))
                    ->placeholder('Sve usluge')
                    ->live(),
                Select::make('location_id')
                    ->label('Samo za lokaciju')
                    ->tip('Prazno = sve lokacije. Predložak za lokaciju ima prednost pred općim. Primjer: upute za parking u Centru.')
                    ->options(fn () => Location::query()->orderBy('sort')->pluck('name', 'id'))
                    ->placeholder('Sve lokacije')
                    ->live(),
                Toggle::make('is_active')
                    ->label('Aktivan')
                    ->tip('Bez aktivnog predloška mail se ne šalje (u mail logu piše "preskočen"). Primjer: isključi drugi podsjetnik.')
                    ->default(true)
                    ->inline(false),
            ]),
            TextInput::make('subject')
                ->label('Naslov')
                ->tip('Naslov smije sadržavati samo {datum}, {vrijeme}, {dan} i {ustanova} — nikad ime pacijenta. Primjer: Podsjetnik: termin {datum} u {vrijeme}.')
                ->required()
                ->maxLength(200)
                ->live(onBlur: true),
            MarkdownEditor::make('body_markdown')
                ->label('Tekst')
                ->tip('Varijable u vitičastim zagradama zamjenjuju se podacima termina. Link piši kao [tekst]({link_termin}). Primjer: Poštovani/a {ime}, …')
                ->required()
                ->toolbarButtons([['bold', 'italic', 'link'], ['bulletList', 'orderedList'], ['undo', 'redo']])
                ->live(onBlur: true),
            Section::make('Varijable')
                ->collapsible()
                ->collapsed()
                ->schema([
                    Text::make(new HtmlString('<ul class="grid gap-1 text-sm sm:grid-cols-2">'.collect(TemplateRenderer::VARIABLES)
                        ->map(fn (string $label, string $name) => '<li><code>{'.e($name).'}</code> — '.e($label).'</li>')
                        ->implode('').'</ul>')),
                ]),
            Section::make('Pregled')
                ->description('Na zadnjem stvarnom terminu (ili primjeru). Ovako će mail izgledati.')
                ->schema([
                    Callout::make('Nepoznate varijable')
                        ->warning()
                        ->description(fn (Get $get) => implode(', ', array_map(fn ($v) => '{'.$v.'}', self::unknown($get))).' — pri slanju se brišu.')
                        ->visible(fn (Get $get) => self::unknown($get) !== []),
                    Html::make(fn (Get $get) => self::preview($get)),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('event')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['service', 'location']))
            ->columns([
                TextColumn::make('name')->label('Naziv')->searchable(),
                TextColumn::make('event')->label('Kada se šalje')->badge()->color('gray'),
                TextColumn::make('offset_minutes')
                    ->label('Prije termina')
                    ->formatStateUsing(fn ($state) => $state ? round($state / 60, 2).' h' : null)
                    ->placeholder('—'),
                TextColumn::make('recipient')->label('Primatelj'),
                TextColumn::make('service.name')->label('Usluga')->placeholder('Sve'),
                TextColumn::make('location.name')->label('Lokacija')->placeholder('Sve'),
                IconColumn::make('is_active')->label('Aktivan')->boolean(),
            ])
            ->filters([
                SelectFilter::make('event')->label('Kada se šalje')->options(MailEvent::class),
                TrashedFilter::make(),
            ])
            ->recordActions([EditAction::make()])
            ->toolbarActions([
                BulkActionGroup::make([DeleteBulkAction::make(), RestoreBulkAction::make()]),
            ]);
    }

    private static function event(Get $get): ?MailEvent
    {
        $event = $get('event');

        return $event instanceof MailEvent ? $event : MailEvent::tryFrom((string) $event);
    }

    /**
     * @return list<string>
     */
    private static function unknown(Get $get): array
    {
        return array_values(array_unique([
            ...TemplateRenderer::unknownIn((string) $get('subject')),
            ...TemplateRenderer::unknownIn((string) $get('body_markdown')),
        ]));
    }

    private static function preview(Get $get): HtmlString
    {
        if (blank($get('body_markdown'))) {
            return new HtmlString('<p class="text-sm text-gray-500">Upiši tekst za pregled.</p>');
        }

        $renderer = app(TemplateRenderer::class);
        $appointment = self::sampleAppointment();
        $rendered = $renderer->render(
            (string) $get('subject'),
            (string) $get('body_markdown'),
            $renderer->variablesFor($appointment, [
                'link_potvrda_rezervacije' => url('/potvrda/primjer'),
                'link_termin' => $appointment->manageUrl() ?? url('/termin/primjer'),
                'agenda' => "| Vrijeme | Pacijent | Usluga |\n|---|---|---|\n| 09:00 | Horvat M. | Primjer |",
            ]),
            preview: true,
        );

        return new HtmlString(
            '<p class="mb-2 text-sm"><strong>Naslov:</strong> '.e($rendered->subject).'</p>'
            .'<iframe title="Pregled maila" sandbox class="h-[32rem] w-full rounded-lg border border-gray-200 bg-white dark:border-white/10" srcdoc="'.e($rendered->html).'"></iframe>'
        );
    }

    /**
     * The latest real appointment, or an unsaved example.
     */
    public static function sampleAppointment(): Appointment
    {
        $latest = Appointment::query()->with(['patient', 'service', 'location', 'user'])->latest('id')->first();

        if ($latest) {
            return $latest;
        }

        $start = CarbonImmutable::now(config('booking.timezone'))->addDays(2)->setTime(9, 30);
        $service = Service::query()->first() ?? new Service(['name' => 'Prvi pregled', 'duration_minutes' => 45]);
        $appointment = new Appointment(['starts_at' => $start, 'ends_at' => $start->addMinutes($service->duration_minutes ?? 45)]);

        $appointment->setRelation('patient', new Patient(['first_name' => 'Marko', 'last_name' => 'Horvat']));
        $appointment->setRelation('service', $service);
        $appointment->setRelation('location', Location::query()->first() ?? new Location(['name' => 'Centar', 'address' => 'Ilica 1, Zagreb']));
        $appointment->setRelation('user', User::query()->first() ?? new User(['name' => 'Ana Horvat']));

        return $appointment;
    }

    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return parent::getRecordRouteBindingEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListEmailTemplates::route('/'),
            'create' => CreateEmailTemplate::route('/create'),
            'edit' => EditEmailTemplate::route('/{record}/edit'),
        ];
    }
}
