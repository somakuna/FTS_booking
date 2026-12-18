<?php

namespace App\Actions\Appointments;

use App\Enums\AppointmentSource;
use App\Enums\AppointmentStatus;
use App\Events\AppointmentCreated;
use App\Exceptions\SlotTakenException;
use App\Models\Appointment;
use App\Models\BookingField;
use App\Models\Location;
use App\Models\Patient;
use App\Models\Service;
use App\Models\User;
use App\Services\Availability\AvailabilityService;
use App\Services\Availability\Slot;
use App\Services\Availability\StaffAssigner;
use App\Settings\BookingSettings;
use App\Support\Token;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The only way to create an appointment (CLAUDE.md rule 4,
 * docs/04-dostupnost.md → Kreiranje bez dvostrukih rezervacija):
 * transaction → lock the user row → re-check the slot → insert.
 *
 * Online (public): rules enforced, user assigned by least_busy when not
 * given, status pending_verification. Staff: status booked; a slot that is
 * not free needs $force and is stored with outside_policy = 1. Staff may
 * set the length by hand ($durationMinutes; online always the service's).
 */
final class CreateAppointment
{
    public function __construct(
        private AvailabilityService $availability,
        private StaffAssigner $assigner,
        private BookingSettings $settings,
    ) {}

    /**
     * @param  array<int|string, mixed>  $answers  booking field id => answer
     *
     * @throws SlotTakenException
     */
    public function __invoke(
        Patient $patient,
        Service $service,
        Location $location,
        CarbonImmutable $start,
        AppointmentSource $source,
        ?User $user = null,
        ?User $createdBy = null,
        bool $force = false,
        array $answers = [],
        ?Appointment $followupOf = null,
        ?CarbonImmutable $now = null,
        bool $notifyPatient = false,
        ?int $durationMinutes = null,
    ): CreatedAppointment {
        $now ??= CarbonImmutable::now();
        $public = $source === AppointmentSource::Online;
        $duration = $public || $durationMinutes === null ? $service->duration_minutes : $durationMinutes;

        if ($duration < 1) {
            throw new \InvalidArgumentException('The duration must be at least one minute.');
        }

        if (! $public && $user === null) {
            throw new \InvalidArgumentException('Staff bookings need a user.');
        }

        $candidateIds = $user ? [$user->id] : $this->freeUsersAt($service, $location, $start, $now);

        if ($candidateIds === []) {
            throw new SlotTakenException;
        }

        $customFields = BookingField::snapshot($service, $answers);

        // Try candidates best-first; a concurrent booking may take one of them.
        foreach ($this->assigner->order($candidateIds, $start, $patient) as $userId) {
            $created = DB::transaction(function () use ($userId, $patient, $service, $location, $start, $source, $createdBy, $force, $public, $customFields, $followupOf, $now, $duration) {
                $locked = User::query()->whereKey($userId)->lockForUpdate()->first();

                if (! $locked) {
                    return null;
                }

                $free = $this->availability->isSlotFree($locked, $location, $service, $start, enforcePolicy: $public, now: $now, durationMinutes: $duration);

                if (! $free && ($public || ! $force)) {
                    return null;
                }

                [$manageToken, $manageHash] = Token::generate();
                [$verificationToken, $verificationHash] = $public ? Token::generate() : [null, null];

                $appointment = Appointment::create([
                    'patient_id' => $patient->id,
                    'user_id' => $locked->id,
                    'location_id' => $location->id,
                    'service_id' => $service->id,
                    'starts_at' => $start,
                    'ends_at' => $start->addMinutes($duration),
                    'blocked_from' => $start->subMinutes($service->buffer_before_minutes),
                    'blocked_until' => $start->addMinutes($duration + $service->buffer_after_minutes),
                    'status' => $public ? AppointmentStatus::PendingVerification : AppointmentStatus::Booked,
                    'source' => $source,
                    'created_by' => $public ? null : $createdBy?->id,
                    'custom_fields' => $customFields === [] ? null : $customFields,
                    'outside_policy' => ! $free,
                    'verification_token_hash' => $verificationHash,
                    'verification_expires_at' => $public ? $now->addMinutes($this->settings->verification_ttl_minutes) : null,
                    'manage_token_hash' => $manageHash,
                    'manage_token_encrypted' => $manageToken,
                    'followup_of_id' => $followupOf?->id,
                ]);

                // Plain update: saving the model would re-encrypt and re-hash all PII.
                Patient::query()->whereKey($patient->id)->update(['last_activity_at' => $now->utc()->format('Y-m-d H:i:s')]);

                // Already in memory: mail listeners need not load them again.
                $appointment->setRelations([
                    'patient' => $patient,
                    'service' => $service,
                    'location' => $location,
                    'user' => $locked,
                ]);

                return new CreatedAppointment($appointment, $manageToken, $verificationToken);
            });

            if ($created) {
                // Online bookings are confirmed by mail only after verification.
                AppointmentCreated::dispatch(
                    $created->appointment,
                    $created->manageToken,
                    $created->verificationToken,
                    $notifyPatient && ! $public,
                );

                return $created;
            }
        }

        throw new SlotTakenException;
    }

    /**
     * @return list<int>
     */
    private function freeUsersAt(Service $service, Location $location, CarbonImmutable $start, CarbonImmutable $now): array
    {
        $slot = $this->availability
            ->slots($service, $location, $start, $start, public: true, now: $now)
            ->first(fn (Slot $slot) => $slot->start->getTimestamp() === $start->getTimestamp());

        return $slot?->userIds ?? [];
    }
}
