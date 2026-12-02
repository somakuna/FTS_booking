<?php

namespace App\Filament\Resources\Patients\Schemas;

use App\Filament\Resources\Patients\PatientResource;
use App\Filament\Support\Tags;
use App\Models\Patient;
use App\Models\Tag;
use App\Services\Patients\DuplicateFinder;
use Carbon\CarbonImmutable;
use Closure;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;

class PatientForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            ...self::components(),
            Tags::input(Tag::TYPE_PATIENT, relationship: true),
        ])->columns(1);
    }

    /**
     * Patient fields; also used for "Novi pacijent" inside the appointment
     * form. While typing, possible duplicates are shown
     * (docs/07-pacijenti.md → Duplikati).
     *
     * @return list<Component|Field>
     */
    public static function components(): array
    {
        return [
            Grid::make(2)->schema([
                TextInput::make('first_name')
                    ->tip('Ime pacijenta. Primjer: Marko.')
                    ->label('Ime')
                    ->required()
                    ->maxLength(100)
                    ->live(onBlur: true),
                TextInput::make('last_name')
                    ->tip('Prezime; za dva prezimena upiši oba. Primjer: Horvat Kovačić.')
                    ->label('Prezime')
                    ->required()
                    ->maxLength(100)
                    ->live(onBlur: true),
                TextInput::make('date_of_birth')
                    ->tip('Datum rođenja kao dd.mm.gggg. Pomaže razlikovati pacijente istog imena. Primjer: 04.05.1980.')
                    ->label('Datum rođenja')
                    ->placeholder('dd.mm.gggg.')
                    ->formatStateUsing(fn (?string $state) => ($date = Patient::parseDate((string) $state))
                        ? CarbonImmutable::createFromFormat('!Y-m-d', $date)->format('d.m.Y.')
                        : $state)
                    ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail) {
                        if (filled($value) && Patient::parseDate((string) $value) === null) {
                            $fail('Upiši datum kao dd.mm.gggg.');
                        }
                    })
                    ->live(onBlur: true),
                TextInput::make('phone')
                    ->tip('Broj u bilo kojem obliku; pretraga ga nalazi i bez razmaka. Primjer: 091 234 5678.')
                    ->label('Telefon')
                    ->tel()
                    ->maxLength(50)
                    ->live(onBlur: true),
                TextInput::make('email')
                    ->tip('Za potvrde i podsjetnike. Primjer: marko.horvat@gmail.com.')
                    ->label('Email')
                    ->email()
                    ->maxLength(255)
                    ->live(onBlur: true),
            ]),
            Callout::make('Mogući duplikati')
                ->warning()
                ->description(fn (Get $get, ?Patient $record) => self::duplicatesHint($get, $record))
                ->visible(fn (Get $get, ?Patient $record) => self::duplicatesHint($get, $record) !== null),
        ];
    }

    /**
     * "Already exists?" hint. Runs only for the fields that identify a
     * patient, so typing a first name alone does not search.
     */
    private static function duplicatesHint(Get $get, ?Patient $record): ?HtmlString
    {
        $data = [
            'first_name' => $get('first_name'),
            'last_name' => $get('last_name'),
            'email' => $get('email'),
            'phone' => $get('phone'),
            'date_of_birth' => $get('date_of_birth'),
        ];

        $similar = self::similar($data, $record?->id);

        if ($similar->isEmpty()) {
            return null;
        }

        $items = $similar->take(5)->map(fn (Patient $p) => sprintf(
            '<li><a href="%s" target="_blank" class="underline">%s</a></li>',
            e(PatientResource::getUrl('view', ['record' => $p])),
            e(self::label($p)),
        ))->implode('');

        return new HtmlString('Postoji sličan pacijent (isti telefon, email ili ime, prezime i datum rođenja):<ul class="mt-1 list-disc ps-5">'.$items.'</ul>');
    }

    /**
     * Memoized per request and input: the hint is evaluated twice per render
     * (visibility and content) and blind indexes are slow on purpose.
     *
     * @param  array<string, mixed>  $data
     * @return Collection<int, Patient>
     */
    private static function similar(array $data, ?int $exceptId): Collection
    {
        return once(fn () => app(DuplicateFinder::class)->similarTo($data, $exceptId));
    }

    /**
     * "Horvat Marko · 15.01.1990. · 091 234 567" for selects and hints.
     */
    public static function label(?Patient $patient): string
    {
        if (! $patient) {
            return '';
        }

        return collect([
            $patient->full_name,
            $patient->dateOfBirthAsDate()?->format('d.m.Y.'),
            $patient->phone,
        ])->filter()->implode(' · ');
    }
}
