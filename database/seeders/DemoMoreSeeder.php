<?php

namespace Database\Seeders;

use App\Actions\Appointments\CreateAppointment;
use App\Enums\Actor;
use App\Enums\AppointmentSource;
use App\Enums\AppointmentStatus;
use App\Enums\FieldType;
use App\Models\Appointment;
use App\Models\BookingField;
use App\Models\Patient;
use App\Models\ScheduleException;
use App\Models\Service;
use App\Models\Tag;
use App\Models\User;
use App\Models\WorkSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use RuntimeException;

/**
 * TEMPORARY: more demo data on top of DemoSeeder (user request 03.12.2026.).
 * ~80 patients (a few possible duplicates), appointments in the last 3 and
 * next 4 weeks laid out along the staff schedules (no overlaps), all
 * statuses, comments and tags. Never in production.
 *
 *   QUEUE_CONNECTION=sync MAIL_MAILER=array DB_DATABASE=fts_booking_e2e php artisan db:seed --class=DemoMoreSeeder
 */
class DemoMoreSeeder extends Seeder
{
    private const FIRST = ['Ana', 'Marija', 'Ivana', 'Katarina', 'Nada', 'Mira', 'Đurđa', 'Snježana', 'Vesna', 'Ljubica', 'Ivan', 'Josip', 'Marko', 'Stjepan', 'Zoran', 'Dražen', 'Željko', 'Goran', 'Tomislav', 'Mirko', 'Šime', 'Čedomir'];

    private const LAST = ['Horvat', 'Kovačević', 'Babić', 'Marić', 'Jurić', 'Novak', 'Kovačić', 'Knežević', 'Vuković', 'Marković', 'Petrović', 'Matić', 'Tomić', 'Pavlović', 'Božić', 'Blažević', 'Grgić', 'Šarić', 'Lovrić', 'Perić', 'Đurić', 'Čolak'];

    private const COMMENTS = [
        'Pacijent uzima 12 lijekova, ponijeti popis s recepta.',
        'Nazvati dan prije, slabije čuje.',
        'Dolazi s kćeri.',
        'Interakcija varfarin + ibuprofen, javiti liječniku.',
        'Prošli put kasnio 20 min.',
        'Traži termin isključivo prijepodne.',
        'Dogovoreno: kontrola za mjesec dana.',
    ];

    private const REASONS = ['Bolest', 'Pacijent nazvao, ne može doći', 'Hospitalizacija', 'Djelatnik spriječen', 'Pogrešno upisan termin'];

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('DemoMoreSeeder se ne pokreće u produkciji.');
        }

        $admin = User::query()->where('email', DemoSeeder::ADMIN_EMAIL)->first()
            ?? throw new RuntimeException('Prvo pokreni DemoSeeder.');
        Auth::setUser($admin);
        mt_srand(2026);

        $patients = $this->patients();
        $this->patientTags($patients);
        $this->appointments($patients, $admin);
    }

    /**
     * @return Collection<int, Patient>
     */
    private function patients(): Collection
    {
        $patients = collect();

        for ($i = 0; $i < 80; $i++) {
            $first = self::FIRST[mt_rand(0, count(self::FIRST) - 1)];
            $last = self::LAST[mt_rand(0, count(self::LAST) - 1)];
            $slug = strtolower(strtr($first.'.'.$last, ['č' => 'c', 'ć' => 'c', 'š' => 's', 'ž' => 'z', 'đ' => 'd', 'Č' => 'c', 'Ć' => 'c', 'Š' => 's', 'Ž' => 'z', 'Đ' => 'd']));

            $patients->push(Patient::query()->create([
                'first_name' => $first,
                'last_name' => $last,
                'email' => mt_rand(1, 10) <= 7 ? "{$slug}{$i}@example.test" : null,
                'phone' => sprintf('09%d %03d %04d', mt_rand(1, 9), mt_rand(100, 999), mt_rand(1000, 9999)),
                'date_of_birth' => sprintf('%04d-%02d-%02d', mt_rand(1935, 1985), mt_rand(1, 12), mt_rand(1, 28)),
                'privacy_consent_at' => now(),
                'last_activity_at' => now(),
            ]));
        }

        // Possible duplicates: same name and date of birth, other contact.
        foreach ($patients->take(4) as $i => $original) {
            $patients->push(Patient::query()->create([
                'first_name' => $original->first_name,
                'last_name' => $original->last_name,
                'email' => null,
                'phone' => sprintf('01 %03d %04d', 300 + $i, 1000 + $i),
                'date_of_birth' => $original->date_of_birth,
                'privacy_consent_at' => now(),
                'last_activity_at' => now(),
            ]));
        }

        return $patients;
    }

    /**
     * @param  Collection<int, Patient>  $patients
     */
    private function patientTags(Collection $patients): void
    {
        foreach (['Polifarmacija' => '#dc2626', 'Teže pokretan' => '#d97706', 'Treba prijevod' => '#7c3aed'] as $name => $color) {
            $tag = Tag::findOrCreate($name, Tag::TYPE_PATIENT);
            $tag->forceFill(['color' => $color])->save();

            $patients->random(6)->each(fn (Patient $patient) => $patient->attachTag($tag));
        }

        foreach (['Prvi dolazak' => '#0891b2', 'Hitno' => '#dc2626', 'Kontrola' => '#16a34a'] as $name => $color) {
            Tag::findOrCreate($name, Tag::TYPE_APPOINTMENT)->forceFill(['color' => $color])->save();
        }
    }

    /**
     * Back-to-back appointments along every schedule row, some slots left free.
     *
     * @param  Collection<int, Patient>  $patients
     */
    private function appointments(Collection $patients, User $admin): void
    {
        $tz = config('booking.timezone');
        $now = CarbonImmutable::now($tz);
        $create = app(CreateAppointment::class);
        $fields = BookingField::query()->get();
        $staff = User::query()->where('id', '!=', $admin->id)->with('services')->get();
        $count = 0;

        for ($day = $now->subWeeks(3)->startOfDay(); $day->lte($now->addWeeks(4)); $day = $day->addDay()) {
            foreach ($staff as $user) {
                if ($this->isOff($user, $day)) {
                    continue;
                }

                $rows = WorkSchedule::query()->with('location.services')
                    ->where('user_id', $user->id)
                    ->where('weekday', $day->dayOfWeekIso)
                    ->validOn($day)
                    ->get();

                foreach ($rows as $row) {
                    $services = $user->services->whereIn('id', $row->location->services->pluck('id'));

                    if ($services->isEmpty()) {
                        continue;
                    }

                    $cursor = CarbonImmutable::parse($day->format('Y-m-d').' '.$row->starts_at, $tz);
                    $end = CarbonImmutable::parse($day->format('Y-m-d').' '.$row->ends_at, $tz);

                    while (true) {
                        /** @var Service $service */
                        $service = $services->random();
                        $length = $service->buffer_before_minutes + $service->duration_minutes + $service->buffer_after_minutes;
                        $start = $cursor->addMinutes($service->buffer_before_minutes);

                        if ($cursor->addMinutes($length)->gt($end)) {
                            break;
                        }

                        // Fuller in the past and near future, emptier further out.
                        $fill = $day->lt($now->addWeek()) ? 65 : 35;

                        if (mt_rand(1, 100) <= $fill) {
                            $appointment = $create(
                                patient: $patients->random(),
                                service: $service,
                                location: $row->location,
                                start: $start,
                                source: [AppointmentSource::Phone, AppointmentSource::Phone, AppointmentSource::InPerson][mt_rand(0, 2)],
                                user: $user,
                                createdBy: $admin,
                                force: true,
                                answers: $this->answers($fields),
                            )->appointment;

                            // Laid out along the schedule: inside the rules (a past slot only
                            // counts as "not free" because it is in the past).
                            Appointment::query()->whereKey($appointment->id)->update(['outside_policy' => false]);

                            $this->finish($appointment, $start, $now);
                            $count++;
                        }

                        $cursor = $cursor->addMinutes($length);
                    }
                }
            }
        }

        $this->command?->info("Termina: {$count}, pacijenata: ".Patient::query()->count());
    }

    private function isOff(User $user, CarbonImmutable $day): bool
    {
        return ScheduleException::query()
            ->where('type', 'closed')
            ->where(fn ($query) => $query->whereNull('user_id')->orWhere('user_id', $user->id))
            ->where('date_from', '<=', $day->format('Y-m-d'))
            ->where('date_until', '>=', $day->format('Y-m-d'))
            ->exists();
    }

    /**
     * @param  Collection<int, BookingField>  $fields
     * @return array<int, mixed>
     */
    private function answers(Collection $fields): array
    {
        if (mt_rand(1, 100) > 60) {
            return [];
        }

        return $fields->mapWithKeys(fn (BookingField $field) => [$field->id => match ($field->type) {
            FieldType::Checkbox => true,
            FieldType::Select, FieldType::Radio => $field->options[array_rand($field->options)],
            FieldType::Text => ['dr. Ivić', 'dr. Perković', 'dr. Matković'][mt_rand(0, 2)],
            FieldType::Textarea => mt_rand(0, 1) ? 'Uzimam i biljne pripravke.' : null,
            FieldType::Date => null,
        }])->filter(fn ($value) => $value !== null)->all();
    }

    /**
     * Past: completed / no-show / cancelled; future: booked / confirmed / cancelled.
     */
    private function finish(Appointment $appointment, CarbonImmutable $start, CarbonImmutable $now): void
    {
        $roll = mt_rand(1, 100);
        $context = ['now' => $now];

        if ($start->lt($now)) {
            match (true) {
                $roll <= 75 => $appointment->transitionTo(AppointmentStatus::Completed, Actor::Clinic, $context),
                $roll <= 87 => $appointment->transitionTo(AppointmentStatus::NoShow, Actor::Clinic, $context),
                default => $appointment->transitionTo(AppointmentStatus::Cancelled, Actor::Clinic, $context + ['reason' => self::REASONS[array_rand(self::REASONS)]]),
            };
        } else {
            match (true) {
                $roll <= 30 => $appointment->transitionTo(AppointmentStatus::PatientConfirmed, Actor::Patient, $context),
                $roll <= 38 => $appointment->transitionTo(AppointmentStatus::Cancelled, Actor::Clinic, $context + ['reason' => self::REASONS[array_rand(self::REASONS)]]),
                default => null,
            };
        }

        if (mt_rand(1, 100) <= 15) {
            $appointment->comments()->create(['body' => self::COMMENTS[array_rand(self::COMMENTS)]]);
        }

        if (mt_rand(1, 100) <= 20) {
            $appointment->attachTag(['Prvi dolazak', 'Hitno', 'Kontrola'][mt_rand(0, 2)], Tag::TYPE_APPOINTMENT);
        }
    }
}
