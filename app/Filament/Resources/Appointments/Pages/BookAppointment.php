<?php

namespace App\Filament\Resources\Appointments\Pages;

use App\Filament\Resources\Appointments\AppointmentResource;
use App\Filament\Resources\Appointments\Schemas\AppointmentBookingForm;
use App\Models\User;
use Carbon\CarbonImmutable;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\Url;

/**
 * "Novi termin" (docs/06-admin.md → Ručni unos termina). Query parameters
 * carry only ids and a time: ?patient=, ?followup=, ?start=, ?user=, ?location=.
 */
class BookAppointment extends CreateRecord
{
    protected static string $resource = AppointmentResource::class;

    protected static ?string $title = 'Novi termin';

    protected static bool $canCreateAnother = false;

    #[Url(as: 'patient')]
    public ?int $prefillPatient = null;

    #[Url(as: 'followup')]
    public ?int $prefillFollowup = null;

    #[Url(as: 'start')]
    public ?string $prefillStart = null;

    #[Url(as: 'user')]
    public ?int $prefillUser = null;

    #[Url(as: 'location')]
    public ?int $prefillLocation = null;

    protected function fillForm(): void
    {
        $this->form->fill(AppointmentBookingForm::prefill(
            patientId: $this->prefillPatient,
            followupOfId: $this->prefillFollowup,
            start: $this->prefillStart ? CarbonImmutable::parse($this->prefillStart) : null,
            userId: $this->prefillUser,
            locationId: $this->prefillLocation,
        ));
    }

    protected function handleRecordCreation(array $data): Model
    {
        /** @var ?User $user */
        $user = auth()->user();

        return AppointmentBookingForm::save($data, $user);
    }

    protected function getRedirectUrl(): string
    {
        return AppointmentResource::getUrl('view', ['record' => $this->getRecord()]);
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Termin je spremljen.';
    }
}
