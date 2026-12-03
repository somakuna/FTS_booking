<?php

namespace Database\Seeders;

use App\Actions\Appointments\CreateAppointment;
use App\Actions\Schedules\SaveWeeklySchedule;
use App\Enums\AppointmentSource;
use App\Enums\FieldType;
use App\Models\BookingField;
use App\Models\Location;
use App\Models\Patient;
use App\Models\ScheduleException;
use App\Models\Service;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * TEMPORARY demo data for local testing of the booking flow (user request
 * 03.12.2026., to be removed with tests/e2e). Never in production.
 *
 *   php artisan migrate:fresh --seed --seeder=DemoSeeder   (on a test DB!)
 *
 * Login: demo@example.test / demo-lozinka-2026
 */
class DemoSeeder extends Seeder
{
    public const ADMIN_EMAIL = 'demo@example.test';

    public const ADMIN_PASSWORD = 'demo-lozinka-2026';

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('DemoSeeder se ne pokreće u produkciji.');
        }

        $this->call(EmailTemplateSeeder::class);

        $admin = User::query()->create(['name' => 'Demo Admin', 'email' => self::ADMIN_EMAIL, 'password' => self::ADMIN_PASSWORD, 'color' => '#334155']);
        $admin->forceFill(['online_booking_enabled' => false])->save();

        // Locations: two open, one closed for online booking.
        $centar = Location::query()->create(['name' => 'Centar', 'address' => 'Ilica 1, Zagreb', 'phone' => '01 2345 678', 'map_url' => 'https://maps.example.test/centar', 'arrival_instructions' => 'Ulaz iz dvorišta, 1. kat.', 'what_to_bring' => 'Popis lijekova i zadnje nalaze.', 'sort' => 1]);
        $trnje = Location::query()->create(['name' => 'Trnje', 'address' => 'Vukovarska 100, Zagreb', 'phone' => '01 8765 432', 'sort' => 2]);
        $dubrava = Location::query()->create(['name' => 'Dubrava', 'address' => 'Avenija Dubrava 50, Zagreb', 'sort' => 3]);
        $dubrava->forceFill(['online_booking_enabled' => false, 'online_booking_message' => 'Za Dubravu se naručite telefonom: 01 1111 222.'])->save();

        // Services with different rules.
        $savjetovanje = Service::query()->create(['name' => 'Savjetovanje', 'description' => 'Pregled svih lijekova koje uzimate.', 'duration_minutes' => 45, 'buffer_after_minutes' => 15, 'patient_instructions' => 'Ponesite sve lijekove u originalnim kutijama.', 'followup_after_days' => 30, 'sort' => 1]);
        $kontrola = Service::query()->create(['name' => 'Kontrola', 'description' => 'Kratka kontrola nakon savjetovanja.', 'duration_minutes' => 30, 'sort' => 2]);
        $pregled = Service::query()->create(['name' => 'Pregled terapije', 'description' => 'Detaljni pregled; rezervacija najmanje 2 dana unaprijed.', 'duration_minutes' => 60, 'min_booking_notice_hours' => 48, 'slot_step_minutes' => 30, 'sort' => 3]);

        $centar->services()->sync([$savjetovanje->id, $kontrola->id]);
        $trnje->services()->sync([$savjetovanje->id, $pregled->id]);
        $dubrava->services()->sync([$savjetovanje->id]);

        // Staff.
        $ana = User::query()->create(['name' => 'Ana Horvat', 'email' => 'ana@example.test', 'password' => self::ADMIN_PASSWORD, 'color' => '#0891b2']);
        $ivo = User::query()->create(['name' => 'Ivo Kovač', 'email' => 'ivo@example.test', 'password' => self::ADMIN_PASSWORD, 'color' => '#16a34a']);
        $marta = User::query()->create(['name' => 'Marta Babić', 'email' => 'marta@example.test', 'password' => self::ADMIN_PASSWORD, 'color' => '#db2777']);

        $ana->services()->sync([$savjetovanje->id, $kontrola->id]);
        $ivo->services()->sync([$savjetovanje->id, $pregled->id, $kontrola->id]);
        $marta->services()->sync([$savjetovanje->id]);

        $week = app(SaveWeeklySchedule::class);
        $row = fn (array $days, Location $location, string $from, string $until) => ['weekdays' => $days, 'location_id' => $location->id, 'starts_at' => $from, 'ends_at' => $until];

        $week($ana, [$row([1, 2, 3, 4, 5], $centar, '08:00', '14:00')]);
        $week($ivo, [
            $row([1, 3], $trnje, '12:00', '19:00'),
            $row([2, 4], $centar, '08:00', '12:00'),
            $row([2, 4], $trnje, '14:00', '18:00'),
        ]);
        $week($marta, [
            $row([5], $centar, '15:00', '19:00'),
            $row([6], $centar, '08:00', '12:00'),
            $row([1], $dubrava, '08:00', '12:00'),
        ]);

        // Marta on holiday next week.
        $nextMonday = CarbonImmutable::now(config('booking.timezone'))->next('Monday');
        ScheduleException::query()->create([
            'user_id' => $marta->id,
            'type' => 'closed',
            'date_from' => $nextMonday->format('Y-m-d'),
            'date_until' => $nextMonday->addDays(6)->format('Y-m-d'),
            'reason' => 'Godišnji',
            'source' => 'manual',
        ]);

        // Extra questions: every type.
        BookingField::query()->create(['label' => 'Pristajem da me ljekarnik nazove ako bude potrebno', 'type' => FieldType::Checkbox, 'is_required' => true, 'applies_to_all_services' => true, 'sort' => 1]);
        BookingField::query()->create(['label' => 'Koliko lijekova uzimate?', 'type' => FieldType::Select, 'options' => ['1–4', '5–9', '10 ili više'], 'is_required' => true, 'applies_to_all_services' => true, 'sort' => 2]);
        BookingField::query()->create(['label' => 'Tko dolazi?', 'type' => FieldType::Radio, 'options' => ['Pacijent', 'Član obitelji'], 'is_required' => false, 'applies_to_all_services' => true, 'sort' => 3]);
        BookingField::query()->create(['label' => 'Liječnik obiteljske medicine', 'type' => FieldType::Text, 'help_text' => 'Ime i prezime.', 'applies_to_all_services' => true, 'sort' => 4]);
        $date = BookingField::query()->create(['label' => 'Datum zadnjeg nalaza', 'type' => FieldType::Date, 'applies_to_all_services' => false, 'sort' => 5]);
        $date->services()->sync([$pregled->id]);
        BookingField::query()->create(['label' => 'Napomena', 'type' => FieldType::Textarea, 'help_text' => 'Što želite da ljekarnik zna unaprijed.', 'applies_to_all_services' => true, 'sort' => 6]);

        // A few patients and booked slots (some times are taken).
        $create = app(CreateAppointment::class);
        $patients = collect([
            ['first_name' => 'Marko', 'last_name' => 'Marić', 'email' => 'marko@example.test', 'phone' => '091 111 1111', 'date_of_birth' => '1950-04-12'],
            ['first_name' => 'Ivana', 'last_name' => 'Kovačić', 'email' => 'ivana@example.test', 'phone' => '092 222 2222', 'date_of_birth' => '1962-11-03'],
            ['first_name' => 'Đuro', 'last_name' => 'Šimić', 'email' => null, 'phone' => '098 333 3333', 'date_of_birth' => '1944-01-30'],
        ])->map(fn (array $data) => Patient::query()->create([...$data, 'privacy_consent_at' => now(), 'last_activity_at' => now()]));

        $tomorrow = CarbonImmutable::now(config('booking.timezone'))->addWeekday()->startOfDay();

        foreach ([[0, '09:00'], [1, '10:00'], [2, '11:00']] as [$i, $time]) {
            $create(
                patient: $patients[$i],
                service: $savjetovanje,
                location: $centar,
                start: CarbonImmutable::parse($tomorrow->format('Y-m-d').' '.$time, config('booking.timezone')),
                source: AppointmentSource::Phone,
                user: $ana,
                createdBy: $admin,
                force: true,
            );
        }
    }
}
