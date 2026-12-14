<?php

namespace App\Filament\Widgets\Concerns;

use App\Models\DayNote;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Support\Icons\Heroicon;
use Guava\Calendar\ValueObjects\CalendarEvent;
use Guava\Calendar\ValueObjects\FetchInfo;
use Illuminate\Support\Collection;

/**
 * "Bilješka dana" (user request 14.12.2026., docs/06-admin.md): a click in
 * the "Bilješke" row at the top of the day/week view (or on a note) opens
 * the day's note; everyone sees it in every column of that day.
 */
trait HasDayNotes
{
    /**
     * @return Collection<int, CalendarEvent>
     */
    protected function dayNoteEvents(FetchInfo $info): Collection
    {
        $tz = config('booking.timezone');
        $columns = $this->columnIds();

        return DayNote::query()
            ->with('user')
            ->where('date', '>=', $info->start->setTimezone($tz)->toDateString())
            ->where('date', '<=', $info->end->setTimezone($tz)->subSecond()->toDateString())
            ->get()
            ->map(function (DayNote $note) use ($tz, $columns) {
                $day = CarbonImmutable::parse($note->date->format('Y-m-d'), $tz);

                return CalendarEvent::make($note)
                    ->title($note->body)
                    ->start($day)
                    ->end($day->addDay())
                    ->allDay()
                    ->resourceIds($columns)
                    ->backgroundColor('#fde68a')
                    ->textColor('#422006')
                    ->startEditable(false)
                    ->durationEditable(false)
                    ->classNames(['fts-day-note'])
                    ->extendedProp('note', self::noteTooltip($note));
            });
    }

    public function dayNoteAction(): Action
    {
        return Action::make('dayNote')
            ->icon(Heroicon::OutlinedPencilSquare)
            ->modalHeading(fn (array $arguments) => 'Bilješka za '.self::noteDate($arguments)->format('d.m.Y.'))
            ->modalWidth('lg')
            ->fillForm(fn (array $arguments) => ['body' => DayNote::forDate(self::noteDate($arguments)->toDateString())?->body])
            ->schema(fn (array $arguments) => [
                Textarea::make('body')
                    ->label('Bilješka')
                    ->tip('Vide je svi na kalendarima, u redu "Bilješke" na vrhu dana. Prazno = obriši bilješku. Primjer: Ana na edukaciji do 10:00.')
                    ->helperText(function () use ($arguments) {
                        $note = DayNote::forDate(self::noteDate($arguments)->toDateString());

                        return $note ? 'Zadnje uredio/la: '.($note->user?->name ?? '—').', '.$note->updated_at->setTimezone(config('booking.timezone'))->format('d.m.Y. H:i') : null;
                    })
                    ->rows(4)
                    ->maxLength(1000)
                    ->autofocus(),
            ])
            ->modalSubmitActionLabel('Spremi')
            ->action(function (array $data, array $arguments) {
                DayNote::put(self::noteDate($arguments)->toDateString(), $data['body'] ?? null, auth()->id());
                $this->refreshRecords();
            });
    }

    protected function mountDayNote(CarbonImmutable $date): void
    {
        $this->mountAction('dayNote', ['note_date' => $date->format('Y-m-d')]);
    }

    /**
     * The date argument round-trips through the browser: only a real "Y-m-d" is accepted.
     *
     * @param  array<string, mixed>  $arguments
     */
    private static function noteDate(array $arguments): CarbonImmutable
    {
        $value = (string) ($arguments['note_date'] ?? '');
        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? CarbonImmutable::createFromFormat('!Y-m-d', $value) : false;

        abort_if($date === false || $date->format('Y-m-d') !== $value, 404);

        return $date;
    }

    private static function noteTooltip(DayNote $note): string
    {
        return '<div class="fts-event-card space-y-1 p-1 text-start text-xs leading-snug">'
            .'<div class="text-sm font-semibold">Bilješka · '.e($note->date->format('d.m.Y.')).'</div>'
            .'<div>'.nl2br(e($note->body)).'</div>'
            .'<div class="opacity-70">'.e($note->user?->name ?? '').'</div>'
            .'</div>';
    }
}
