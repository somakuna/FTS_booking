<?php

namespace App\Actions\Appointments;

use App\Enums\AppointmentSource;
use App\Enums\AppointmentStatus;
use App\Exceptions\SlotTakenException;
use App\Exceptions\TooManyPendingBookings;
use App\Models\Appointment;
use App\Models\Comment;
use App\Models\Location;
use App\Models\Patient;
use App\Models\Service;
use App\Models\Tag;
use App\Services\Patients\OnlinePatientResolver;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Public booking, after the form was validated (Turnstile, honeypot and the
 * IP rate limit are checked by the wizard): find or create the patient,
 * then CreateAppointment (online). The answer to the visitor is the same
 * whether the patient existed or not.
 */
final class BookOnline
{
    public const MAX_PENDING_PER_EMAIL = 2;

    public const CHECK_CONTACT_TAG = 'provjeri-kontakt';

    public function __construct(
        private CreateAppointment $create,
        private OnlinePatientResolver $patients,
    ) {}

    /**
     * @param  array{first_name: string, last_name: string, email: string, phone: string, date_of_birth: string}  $person
     * @param  array<int|string, mixed>  $answers
     *
     * @throws SlotTakenException
     * @throws TooManyPendingBookings
     */
    public function __invoke(
        Service $service,
        Location $location,
        CarbonImmutable $start,
        array $person,
        array $answers = [],
        ?CarbonImmutable $now = null,
    ): CreatedAppointment {
        $now ??= CarbonImmutable::now();

        if ($this->pendingForEmail($person['email'], $now) >= self::MAX_PENDING_PER_EMAIL) {
            throw new TooManyPendingBookings;
        }

        // One transaction: a slot taken meanwhile leaves no new patient behind.
        return DB::transaction(function () use ($service, $location, $start, $person, $answers, $now) {
            $resolved = $this->patients->resolve($person, $now);

            $created = ($this->create)(
                patient: $resolved['patient'],
                service: $service,
                location: $location,
                start: $start,
                source: AppointmentSource::Online,
                answers: $answers,
                now: $now,
            );

            if ($resolved['contact_differs']) {
                $this->flagDifferentContact($created->appointment, $person);
            }

            return $created;
        });
    }

    /**
     * Active (not yet expired) pending bookings of patients with this email.
     */
    private function pendingForEmail(string $email, CarbonImmutable $now): int
    {
        $email = mb_strtolower(trim($email));

        $patientIds = Patient::query()
            ->whereBlind('email', 'email_idx', $email)
            ->limit(50)
            ->get()
            ->filter(fn (Patient $p) => mb_strtolower(trim((string) $p->email)) === $email)
            ->modelKeys();

        if ($patientIds === []) {
            return 0;
        }

        return Appointment::query()
            ->whereIn('patient_id', $patientIds)
            ->where('status', AppointmentStatus::PendingVerification->value)
            ->where('verification_expires_at', '>', $now->utc()->format('Y-m-d H:i:s'))
            ->count();
    }

    /**
     * The stored contact is kept; the new one goes into an (encrypted)
     * internal comment and the appointment gets a tag for staff.
     *
     * @param  array{email: string, phone: string}  $person
     */
    private function flagDifferentContact(Appointment $appointment, array $person): void
    {
        $comment = new Comment([
            'body' => "Pacijent je pri rezervaciji naveo drugačiji kontakt.\nEmail: {$person['email']}\nTelefon: {$person['phone']}",
        ]);
        $comment->commentable()->associate($appointment);
        $comment->save();

        $appointment->attachTag(self::CHECK_CONTACT_TAG, Tag::TYPE_APPOINTMENT);
    }
}
