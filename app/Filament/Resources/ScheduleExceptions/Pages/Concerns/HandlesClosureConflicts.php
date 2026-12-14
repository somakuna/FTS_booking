<?php

namespace App\Filament\Resources\ScheduleExceptions\Pages\Concerns;

use App\Filament\Resources\Appointments\AppointmentResource;
use App\Models\ScheduleException;
use App\Services\Availability\ClosureConflicts;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;

/**
 * A closure saved over existing appointments (user request 05.12.2026.):
 * nothing is changed automatically; "Riješi termine" opens the appointment
 * list filtered to exactly those, where they are reassigned, moved or
 * cancelled (docs/04-dostupnost.md → Zatvaranje s postojećim terminima).
 */
trait HandlesClosureConflicts
{
    public static function resolveConflictsUrl(ScheduleException $exception): string
    {
        return AppointmentResource::getUrl('index', ['filters' => ['closure' => ['exception' => $exception->id]]]);
    }

    /**
     * @param  ?string  $who  staff name when several exceptions were saved at once
     */
    protected function notifyClosureConflicts(?ScheduleException $exception = null, ?string $who = null): void
    {
        /** @var ScheduleException $exception */
        $exception ??= $this->getRecord();
        $count = app(ClosureConflicts::class)->forException($exception)->count();

        if ($count === 0) {
            return;
        }

        Notification::make()
            ->warning()
            ->title('U zatvorenom vremenu ima termina'.($who ? " ({$who})" : '').": {$count}")
            ->body('Nisu promijenjeni. Prebaci ih na drugog djelatnika, premjesti ili otkaži.')
            ->persistent()
            ->actions([
                Action::make('resolve')
                    ->label('Riješi termine')
                    ->button()
                    ->url(self::resolveConflictsUrl($exception)),
            ])
            ->send();
    }

    protected function resolveConflictsAction(): Action
    {
        return Action::make('resolveConflicts')
            ->label(fn () => 'Riješi termine ('.app(ClosureConflicts::class)->forException($this->getRecord())->count().')')
            ->icon(Heroicon::OutlinedExclamationTriangle)
            ->color('warning')
            ->visible(fn () => app(ClosureConflicts::class)->forException($this->getRecord())->isNotEmpty())
            ->url(fn () => self::resolveConflictsUrl($this->getRecord()));
    }
}
