<?php

namespace App\Http\Controllers;

use App\Actions\Appointments\CancelAppointment;
use App\Actions\Appointments\VerifyAppointment;
use App\Enums\Actor;
use App\Enums\AppointmentStatus;
use App\Exceptions\InvalidStatusTransition;
use App\Models\Appointment;
use App\Services\Availability\BookingPolicy;
use App\Support\Token;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;

/**
 * Links from the mails (docs/05-javni-booking.md → Tokeni i linkovi).
 * GET only shows; every change is a POST (CSRF), so link scanners in mail
 * clients cannot confirm or cancel anything.
 */
class AppointmentLinkController extends Controller
{
    public function showVerification(string $token): Response
    {
        $appointment = VerifyAppointment::findPending($token);

        if (! $appointment) {
            return $this->page('invalid', status: 404);
        }

        return match (true) {
            VerifyAppointment::isExpired($appointment) => $this->page('expired'),
            $appointment->status === AppointmentStatus::PendingVerification => $this->page('verify', $appointment, ['token' => $token]),
            default => $this->page('already-verified', $appointment),
        };
    }

    public function verify(string $token, VerifyAppointment $verify): RedirectResponse|Response
    {
        $appointment = VerifyAppointment::findPending($token);

        if (! $appointment) {
            return $this->page('invalid', status: 404);
        }

        if (VerifyAppointment::isExpired($appointment)) {
            return $this->page('expired');
        }

        if ($appointment->status !== AppointmentStatus::PendingVerification) {
            return $this->page('already-verified', $appointment);
        }

        $manageToken = $verify($appointment);

        return redirect()->route('appointment.manage', $manageToken)->with('booking_status', __('booking.manage.verified'));
    }

    public function manage(string $token): Response
    {
        $appointment = $this->findManaged($token);

        if (! $appointment) {
            return $this->page('invalid', status: 404);
        }

        if ($this->isPast($appointment)) {
            return $this->page('past', $appointment);
        }

        return $this->page('manage', $appointment, [
            'token' => $token,
            'canConfirm' => $appointment->status->canTransitionTo(AppointmentStatus::PatientConfirmed, Actor::Patient),
            'canCancel' => $this->canCancel($appointment),
            'cancelLocked' => $appointment->status->canTransitionTo(AppointmentStatus::Cancelled, Actor::Patient) && ! $this->canCancel($appointment),
        ]);
    }

    public function confirm(string $token): RedirectResponse|Response
    {
        $appointment = $this->findManaged($token);

        if (! $appointment || $this->isPast($appointment)) {
            return $this->page('invalid', status: 404);
        }

        try {
            $appointment->transitionTo(AppointmentStatus::PatientConfirmed, Actor::Patient);
        } catch (InvalidStatusTransition) {
            return redirect()->route('appointment.manage', $token);
        }

        return redirect()->route('appointment.manage', $token)->with('booking_status', __('booking.manage.confirmed'));
    }

    public function cancel(string $token, CancelAppointment $cancel): RedirectResponse|Response
    {
        $appointment = $this->findManaged($token);

        if (! $appointment || $this->isPast($appointment)) {
            return $this->page('invalid', status: 404);
        }

        try {
            $cancel($appointment, Actor::Patient);
        } catch (InvalidStatusTransition) {
            // Too late (or not cancellable): the page explains whom to call.
            return redirect()->route('appointment.manage', $token);
        }

        return redirect()->route('appointment.manage', $token)->with('booking_status', __('booking.manage.cancelled'));
    }

    private function findManaged(string $token): ?Appointment
    {
        return Appointment::query()
            ->with(['service', 'location'])
            ->where('manage_token_hash', Token::hash($token))
            ->whereNot('status', AppointmentStatus::PendingVerification->value)
            ->first();
    }

    /** The link works until a day after the start. */
    private function isPast(Appointment $appointment): bool
    {
        return CarbonImmutable::now()->gt($appointment->starts_at->addDay());
    }

    private function canCancel(Appointment $appointment): bool
    {
        return $appointment->status->canTransitionTo(AppointmentStatus::Cancelled, Actor::Patient)
            && BookingPolicy::for($appointment->service)->canCancel($appointment->starts_at, CarbonImmutable::now());
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function page(string $state, ?Appointment $appointment = null, array $data = [], int $status = 200): Response
    {
        return response()
            ->view('booking.link', ['state' => $state, 'appointment' => $appointment, ...$data], $status)
            ->header('Cache-Control', 'no-store, private')
            ->header('Referrer-Policy', 'no-referrer');
    }
}
