<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\MyCalendar;
use App\Models\User;
use App\Services\Calendar\StaffCalendarFeed;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

class MyCalendarPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserCircle;

    protected static string|UnitEnum|null $navigationGroup = 'Rad';

    protected static ?int $navigationSort = 30;

    protected static ?string $navigationLabel = 'Moj kalendar';

    protected static ?string $title = 'Moj kalendar';

    protected static ?string $slug = 'moj-kalendar';

    protected function getFooterWidgets(): array
    {
        return [MyCalendar::class];
    }

    /** Legend of the status marks (above the calendar, which is a footer widget). */
    public function content(Schema $schema): Schema
    {
        return $schema->components([View::make('filament.calendar.legend')]);
    }

    public function getFooterWidgetsColumns(): int|array
    {
        return 1;
    }

    protected function getHeaderActions(): array
    {
        return [$this->calendarFeedAction()];
    }

    /**
     * Secret .ics link for Google / Apple / Outlook on the phone
     * (docs/06-admin.md → Pretplata na kalendar).
     */
    public function calendarFeedAction(): Action
    {
        return Action::make('calendarFeed')
            ->label('Pretplata na mobitelu')
            ->icon(Heroicon::OutlinedDevicePhoneMobile)
            ->color('gray')
            ->modalHeading('Pretplata na kalendar')
            ->modalWidth('2xl')
            ->fillForm(fn () => ['url' => $this->me()->calendarFeedUrl()])
            ->schema(fn () => $this->me()->calendarFeedUrl() ? [
                TextInput::make('url')
                    ->tip('Tajni link na tvoje termine. Dodaj ga u kalendar na mobitelu; ne dijeli ga s drugima. Primjer: Google kalendar → Dodaj kalendar → S URL-a.')
                    ->label('Tvoj link')
                    ->readOnly()
                    ->copyable(copyMessage: 'Kopirano'),
                Text::make('Google kalendar (na računalu, calendar.google.com): Ostali kalendari → + → S URL-a → zalijepi link. Google ga osvježava rijetko, svakih nekoliko sati.'),
                Text::make('iPhone: Postavke → Kalendar → Računi → Dodaj račun → Ostalo → Dodaj pretplaćeni kalendar → zalijepi link.'),
                Text::make('Outlook: Dodaj kalendar → Pretplata s weba → zalijepi link.'),
                Text::make('U kalendaru su tvoji termini od '.StaffCalendarFeed::DAYS_BACK.' dana unatrag do '.StaffCalendarFeed::DAYS_AHEAD.' dana unaprijed: usluga, lokacija i vrijeme, bez podataka o pacijentu. Otkazani nestaju sami.'),
                Text::make('"Napravi novi link" poništava postojeći (npr. ako je link dospio do nekoga drugog); novi tada treba ponovno dodati na mobitel.'),
            ] : [
                Text::make('Dobit ćeš tajni link koji dodaš u Google kalendar, Apple kalendar ili Outlook na mobitelu; tvoji termini se tamo dalje pojavljuju sami.'),
                Text::make('U kalendaru su samo usluga, lokacija i vrijeme, bez podataka o pacijentu (Google i Apple link dohvaćaju sa svojih servera).'),
            ])
            ->modalSubmitActionLabel(fn () => $this->me()->calendarFeedUrl() ? 'Napravi novi link' : 'Napravi link')
            ->modalCancelActionLabel('Zatvori')
            ->extraModalFooterActions(fn () => $this->me()->calendarFeedUrl() ? [
                Action::make('disableCalendarFeed')
                    ->label('Isključi pretplatu')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading('Isključiti pretplatu?')
                    ->modalDescription('Postojeći link prestaje raditi; kalendar na mobitelu se više neće osvježavati.')
                    ->cancelParentActions()
                    ->action(function () {
                        $this->me()->disableCalendarFeed();
                        Notification::make()->success()->title('Pretplata je isključena')->send();
                    }),
            ] : [])
            ->action(function () {
                $hadLink = $this->me()->calendarFeedUrl() !== null;
                $this->me()->regenerateCalendarFeed();

                Notification::make()->success()
                    ->title($hadLink ? 'Napravljen je novi link' : 'Link je napravljen')
                    ->body($hadLink ? 'Stari link više ne radi: u kalendaru na mobitelu zamijeni ga novim.' : null)
                    ->send();

                // Reopen to show the link.
                $this->replaceMountedAction('calendarFeed');
            });
    }

    private function me(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }
}
