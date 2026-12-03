<?php

namespace App\Filament\Resources\EmailTemplates\Pages;

use App\Filament\Resources\EmailTemplates\EmailTemplateResource;
use App\Models\EmailTemplate;
use App\Models\User;
use App\Services\Mail\AppointmentMailer;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;

class EditEmailTemplate extends EditRecord
{
    protected static string $resource = EmailTemplateResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('sendTest')
                ->label('Pošalji testni mail')
                ->icon(Heroicon::OutlinedPaperAirplane)
                ->color('gray')
                ->requiresConfirmation()
                ->modalHeading('Pošalji testni mail')
                ->modalDescription(fn () => 'Spremljena verzija predloška ide na vašu adresu ('.auth()->user()?->email.'), s podacima zadnjeg termina.')
                ->action(function (EmailTemplate $record, AppointmentMailer $mailer) {
                    /** @var User $user */
                    $user = auth()->user();
                    $mailer->test($record, $user, EmailTemplateResource::sampleAppointment());

                    Notification::make()->success()->title('Testni mail je poslan.')->body('Status je u Mail logu.')->send();
                }),
            DeleteAction::make(),
            RestoreAction::make(),
        ];
    }
}
