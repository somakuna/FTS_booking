<?php

namespace App\Http\Controllers;

use App\Actions\Appointments\CancelAppointment;
use App\Actions\Appointments\VerifyAppointment;
use App\Enums\Actor;
use App\Enums\AppointmentStatus;
use App\Exceptions\InvalidStatusTransition;
use App\Models\Appointment;
use App\Services\Availability\BookingPolicy;
use App\Services\Mail\IcsCalendar;
use App\Settings\BookingSettings;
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
    public function __construct(private BookingSettings $settings) {}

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
            'canAddToCalendar' => $this->isUpcoming($appointment),
            'canConfirm' => $this->canConfirm($appointment),
            // Too early to confirm: from when it will be possible (local time).
            'confirmOpensAt' => $this->confirmableStatus($appointment) && ! $this->canConfirm($appointment)
                ? $this->confirmOpensAt($appointment)->setTimezone(config('booking.timezone'))->format('d.m.Y. H:i')
                : null,
            'canCancel' => $this->canCancel($appointment),
            'cancelLocked' => $appointment->status->canTransitionTo(AppointmentStatus::Cancelled, Actor::Patient) && ! $this->canCancel($appointment),
        ]);
    }

    /**
     * "Dodaj u kalendar" on the manage page: the same .ics as the mail
     * attachment (same UID, so adding it twice updates one event).
     * Only service, place and time, no patient data.
     */
    public function calendar(string $token, IcsCalendar $ics): Response
    {
        $appointment = $this->findManaged($token);

        if (! $appointment || ! $this->isUpcoming($appointment)) {
            return $this->page('invalid', status: 404);
        }

        return response($ics->forAppointment($appointment), 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="termin.ics"',
            'Cache-Control' => 'no-store, private',
            'Referrer-Policy' => 'no-referrer',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }

    public function confirm(string $token): RedirectResponse|Response
    {
        $appointment = $this->findManaged($token);

        if (! $appointment || $this->isPast($appointment)) {
            return $this->page('invalid', status: 404);
        }

        if (! $this->canConfirm($appointment)) {
            // Too early (or already confirmed): the page explains.
            return redirect()->route('appointment.manage', $token);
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

    /** Still ahead and not cancelled: worth putting into a calendar. */
    private function isUpcoming(Appointment $appointment): bool
    {
        return in_array($appointment->status, [AppointmentStatus::Booked, AppointmentStatus::PatientConfirmed], true)
            && $appointment->ends_at->isFuture();
    }

    private function confirmableStatus(Appointment $appointment): bool
    {
        return $appointment->status->canTransitionTo(AppointmentStatus::PatientConfirmed, Actor::Patient);
    }

    /**
     * General setting confirm_window_hours (user request 11.12.2026.):
     * online confirmation opens only N hours before the start, so nobody
     * confirms a week ahead.
     */
    private function canConfirm(Appointment $appointment): bool
    {
        return $this->confirmableStatus($appointment)
            && CarbonImmutable::now()->gte($this->confirmOpensAt($appointment));
    }

    private function confirmOpensAt(Appointment $appointment): CarbonImmutable
    {
        $hours = $this->settings->confirm_window_hours;

        return $hours > 0 ? $appointment->starts_at->subHours($hours) : CarbonImmutable::createFromTimestamp(0);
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
