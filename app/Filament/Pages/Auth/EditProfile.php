<?php

namespace App\Filament\Pages\Auth;

use App\Models\User;
use App\Services\Calendar\StaffCalendarFeed;
use Filament\Actions\Action;
use Filament\Auth\Pages\EditProfile as BaseEditProfile;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontFamily;
use Filament\Support\Icons\Heroicon;

/**
 * Profile (user menu → Profil) with the personal calendar subscription:
 * set up once, so it lives here and not above the calendar
 * (user request 04.12.2026.; docs/06-admin.md → Pretplata na kalendar).
 */
class EditProfile extends BaseEditProfile
{
    public function form(Schema $schema): Schema
    {
        $schema = parent::form($schema);

        return $schema->components([
            ...$schema->getComponents(),
            // Own view, not a setting for everyone (user request 14.12.2026.).
            Toggle::make('calendar_weekends')
                ->label('Subote i nedjelje u kalendaru')
                ->tip('Isključeno: kalendari prikazuju samo ponedjeljak–petak (više mjesta za radne dane). Vrijedi samo za tebe. Primjer: isključi ako vikendom nitko ne radi.'),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Actions::make([$this->homeAction()]),
            ...parent::content($schema)->getComponents(),
            $this->calendarFeedSection(),
        ]);
    }

    /** The profile has no sidebar: a clear way back (user request 14.12.2026.). */
    public function homeAction(): Action
    {
        return Action::make('home')
            ->label('Natrag na početnu')
            ->tooltip('Na stranicu Moj dan. Nespremljene izmjene profila se ne spremaju.')
            ->icon(Heroicon::OutlinedArrowLeft)
            ->color('gray')
            ->link()
            ->url(filament()->getUrl());
    }

    protected function calendarFeedSection(): Component
    {
        return Section::make('Pretplata na kalendar (mobitel)')
            ->compact()
            ->secondary()
            ->schema(fn () => $this->me()->calendarFeedUrl() ? [
                Text::make('Tvoj tajni link (ne dijeli ga s drugima):'),
                Text::make($this->me()->calendarFeedUrl())
                    ->fontFamily(FontFamily::Mono)
                    ->copyable()
                    ->copyMessage('Kopirano'),
                Text::make('Google kalendar (na računalu, calendar.google.com): Ostali kalendari → + → S URL-a → zalijepi link. Google ga osvježava rijetko, svakih nekoliko sati.'),
                Text::make('iPhone: Postavke → Kalendar → Računi → Dodaj račun → Ostalo → Dodaj pretplaćeni kalendar → zalijepi link.'),
                Text::make('Outlook: Dodaj kalendar → Pretplata s weba → zalijepi link.'),
                Text::make('U kalendaru su tvoji termini od '.StaffCalendarFeed::DAYS_BACK.' dana unatrag do '.StaffCalendarFeed::DAYS_AHEAD.' dana unaprijed: usluga, lokacija i vrijeme, bez podataka o pacijentu. Otkazani nestaju sami.'),
                Actions::make([$this->regenerateCalendarFeedAction(), $this->disableCalendarFeedAction()]),
            ] : [
                Text::make('Tajni link koji dodaš u Google kalendar, Apple kalendar ili Outlook na mobitelu; tvoji termini se tamo dalje pojavljuju sami. Samo usluga, lokacija i vrijeme, bez podataka o pacijentu.'),
                Actions::make([$this->regenerateCalendarFeedAction()]),
            ]);
    }

    public function regenerateCalendarFeedAction(): Action
    {
        return Action::make('regenerateCalendarFeed')
            ->label(fn () => $this->me()->calendarFeedUrl() ? 'Napravi novi link' : 'Napravi link')
            ->icon(Heroicon::OutlinedDevicePhoneMobile)
            ->color(fn () => $this->me()->calendarFeedUrl() ? 'gray' : 'primary')
            ->requiresConfirmation(fn () => $this->me()->calendarFeedUrl() !== null)
            ->modalHeading('Napraviti novi link?')
            ->modalDescription('Stari link prestaje raditi (npr. ako je dospio do nekoga drugog); novi treba ponovno dodati na mobitel.')
            ->action(function () {
                $hadLink = $this->me()->calendarFeedUrl() !== null;
                $this->me()->regenerateCalendarFeed();

                Notification::make()->success()
                    ->title($hadLink ? 'Napravljen je novi link' : 'Link je napravljen')
                    ->body($hadLink ? 'Stari link više ne radi: u kalendaru na mobitelu zamijeni ga novim.' : null)
                    ->send();
            });
    }

    public function disableCalendarFeedAction(): Action
    {
        return Action::make('disableCalendarFeed')
            ->label('Isključi pretplatu')
            ->color('danger')
            ->link()
            ->requiresConfirmation()
            ->modalHeading('Isključiti pretplatu?')
            ->modalDescription('Postojeći link prestaje raditi; kalendar na mobitelu se više neće osvježavati.')
            ->action(function () {
                $this->me()->disableCalendarFeed();
                Notification::make()->success()->title('Pretplata je isključena')->send();
            });
    }

    private function me(): User
    {
        /** @var User $user */
        $user = $this->getUser();

        return $user;
    }
}
