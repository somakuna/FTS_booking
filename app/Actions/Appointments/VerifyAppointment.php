<?php

namespace App\Actions\Appointments;

use App\Enums\Actor;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Support\Token;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Email verification of an online booking (docs/05-javni-booking.md →
 * Tokeni i linkovi): pending_verification → booked.
 *
 * The manage token is issued anew here: the database holds only hashes,
 * and the "booked" mail (Faza 6) is the first one with the manage link —
 * it gets the plain token from the status event context (`manage_token`).
 */
final class VerifyAppointment
{
    /**
     * @return string the new plain manage token
     */
    public function __invoke(Appointment $appointment, ?CarbonImmutable $now = null): string
    {
        $now ??= CarbonImmutable::now();

        return DB::transaction(function () use ($appointment, $now) {
            [$plain, $hash] = Token::generate();

            // The verification link stays known, so a second click shows
            // "already confirmed"; the status allows the transition only once.
            $appointment->manage_token_hash = $hash;

            $appointment->transitionTo(AppointmentStatus::Booked, Actor::Patient, [
                'now' => $now,
                'manage_token' => $plain,
            ]);

            return $plain;
        });
    }

    public static function findPending(string $token): ?Appointment
    {
        return Appointment::query()
            ->with(['service', 'location'])
            ->where('verification_token_hash', Token::hash($token))
            ->first();
    }

    public static function isExpired(Appointment $appointment, ?CarbonImmutable $now = null): bool
    {
        return $appointment->status === AppointmentStatus::Expired
            || ($appointment->status === AppointmentStatus::PendingVerification
                && $appointment->verification_expires_at?->lte($now ?? CarbonImmutable::now()));
    }
}
