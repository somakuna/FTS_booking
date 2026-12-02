<?php

namespace Database\Factories;

use App\Enums\AppointmentSource;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Location;
use App\Models\Patient;
use App\Models\Service;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Test data only. Real appointments are created via CreateAppointment (Faza 3).
 *
 * @extends Factory<Appointment>
 */
class AppointmentFactory extends Factory
{
    public function definition(): array
    {
        $start = CarbonImmutable::parse('next monday 09:00', config('booking.timezone'));

        return [
            'patient_id' => Patient::factory(),
            'user_id' => User::factory(),
            'location_id' => Location::factory(),
            'service_id' => Service::factory(),
            'starts_at' => $start,
            'ends_at' => $start->addMinutes(30),
            'blocked_from' => $start,
            'blocked_until' => $start->addMinutes(30),
            'status' => AppointmentStatus::Booked,
            'source' => AppointmentSource::Phone,
        ];
    }

    /**
     * Start at a local time; ends/blocked computed from the service (with buffers).
     */
    public function at(CarbonImmutable|string $start, ?Service $service = null): static
    {
        return $this->state(function (array $attributes) use ($start, $service) {
            $service ??= isset($attributes['service_id']) && is_int($attributes['service_id'])
                ? Service::find($attributes['service_id'])
                : null;
            $start = $start instanceof CarbonImmutable ? $start : CarbonImmutable::parse($start, config('booking.timezone'));
            $duration = $service->duration_minutes ?? 30;

            return array_filter([
                'service_id' => $service?->id,
                'starts_at' => $start,
                'ends_at' => $start->addMinutes($duration),
                'blocked_from' => $start->subMinutes($service->buffer_before_minutes ?? 0),
                'blocked_until' => $start->addMinutes($duration + ($service->buffer_after_minutes ?? 0)),
            ], fn ($value) => $value !== null);
        });
    }

    public function status(AppointmentStatus $status): static
    {
        return $this->state(fn () => ['status' => $status]);
    }

    public function pendingUntil(CarbonImmutable $expiresAt): static
    {
        return $this->state(fn () => [
            'status' => AppointmentStatus::PendingVerification,
            'source' => AppointmentSource::Online,
            'verification_expires_at' => $expiresAt,
        ]);
    }
}
