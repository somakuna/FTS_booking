# 04 — Dostupnost, pravila, iznimke, prekidači

Sve u `App\Services\Availability`. Izračun u `Europe/Zagreb`, spremanje u UTC.

## Pravila rezerviranja (`BookingPolicy`)
```php
$policy = BookingPolicy::for($service);
$policy->slotStep();          // service->slot_step_minutes ?? settings
$policy->minBookingNotice();  // sati
$policy->minCancelNotice();   // sati
$policy->maxBookingDays();
```
Vrijednost usluge ima prednost; `null` znači globalna postavka. Najava se računa u stvarnim satima.

Pravila vrijede **samo za javni booking i link za otkazivanje**. Admin ih može zaobići; tada `outside_policy = 1` i UI prikazuje upozorenje.

## Prekidač online bookinga (`OnlineBookingGate`)
Razina je otvorena ako vrijedi `enabled && !(danas ∈ [paused_from, paused_until])`.
Javni booking za kombinaciju (korisnik, lokacija) moguć je samo ako su otvorene **sve tri** razine: globalno, lokacija i korisnik.
- Globalno zatvoreno: javna stranica prikazuje samo `online_booking_message`.
- Lokacija zatvorena: lokacija se ne nudi (ili se prikazuje kao nedostupna s porukom).
- Korisnik zatvoren: njegovi slotovi se ne nude javno.
- **Usluga** (zahtjev korisnika 18.12.2026.) ima samo `is_active` i `online_booking_enabled`, bez pauze. Tri stanja: aktivna i online (pacijenti i osoblje), aktivna bez online ("samo osoblje": nema je na javnoj stranici, `candidates()` za `$public` ne vraća nikoga, osoblje je upisuje ručno), neaktivna (nitko). Lokacija koja ima samo takve usluge ne prikazuje se javno (`Service::scopeBookableOnline`).
Postojeći termini, podsjetnici, linkovi za otkazivanje i interni unos rade uvijek.

## Algoritam slobodnih termina
Ulaz: `service`, `location`, raspon datuma, opcionalno `user`.

Kandidati: korisnici koji su `is_active`, imaju uslugu (`service_user`), lokacija ima uslugu (`location_service`) i (za javni booking) prolaze `OnlineBookingGate`.

Za svakog kandidata i svaki datum D u rasponu:
0. **Dnevni limit usluge** (`services.max_per_day`): ako korisnik na D (lokalni dan, sve lokacije) već ima toliko termina te usluge sa statusom koji zauzima vrijeme, D se preskače. Vrijedi i za interni unos i za `isSlotFree` (provjera prije upisa); premještanje ne broji sam sebe. Osoblje ga svjesno prekoračuje preko "Ručno vrijeme" + kućice (`outside_policy = 1`). `booking:diagnose` ispisuje "dosegnut dnevni limit usluge (2/2)". Zahtjev korisnika 11.12.2026.
1. **Osnova** = `work_schedules` za korisnika, lokaciju, `weekday(D)` i valjanost na D.
2. **+** iznimke `extra_open` (korisnik + lokacija, D).
3. **−** iznimke `closed` koje pokrivaju D, a odnose se na korisnika:
   `(user_id IS NULL OR user_id = U) AND (location_id IS NULL OR location_id = L)`.
   Vrijeme `null` znači cijeli dan.
4. **−** zauzeto: termini korisnika **na svim lokacijama** sa statusom koji zauzima vrijeme (`09-statusi.md`), interval `[blocked_from, blocked_until)`. Za `pending_verification` samo ako `verification_expires_at > now`.
5. **Slotovi:** kandidati početka S poravnati na sat (`minute % step == 0`, računato od ponoći). Slot je valjan ako cijeli interval `[S − buffer_before, S + duration + buffer_after)` stane u slobodni interval.
6. **Filtar pravila (javno):** `S ≥ now + minBookingNotice` i `D ≤ today + maxBookingDays`.

Izlaz: `Collection<Slot{start: CarbonImmutable, userIds: int[]}>`.

Za kalendar na javnoj stranici postoji `availableDays(service, location, month)`, cache 60 s (ključ uključuje verziju koja se povećava na svakoj promjeni termina, rasporeda ili iznimke).

`IntervalSet` je mala klasa s metodama `add`, `subtract`, `intersect`, `fits(start, end)` nad poluotvorenim intervalima. Pokriti testovima.

### Implementacija (Faza 2)
- `slots(service, location, from, until, ?user, public = true)`: `public = false` je interni unos, bez prekidača i bez pravila najave i horizonta; prošla vremena se ne nude nikome. `isSlotFree(user, location, service, start, enforcePolicy, ignoreAppointmentId)`: uz `enforcePolicy` provjerava i poravnanje na korak. `freeIntervals(user, location, date)`.
- `IntervalSet` radi na apsolutnom vremenu (Unix sekunde), pa za DST nema posebnih slučajeva. Lokalna vremena koja ne postoje (proljetni skok 02:00–03:00) se preskaču.
- Redoslijed je kao u algoritmu: `closed` pobjeđuje `extra_open` istog dana. Ako treba raditi na blagdan, uredi ili obriši blagdan.
- Za sve kandidate zajedno i cijeli raspon rade se 3 upita (raspored, iznimke, termini; `whereIn user_id`), ne upiti po danu ni po korisniku. Broj upita ne raste s brojem djelatnika (test "same number of queries").
- Verzija cachea (`availability:version`) mijenja se na `saved`/`deleted` modela `Appointment`, `WorkSchedule`, `ScheduleException`, `Service`, `Location` i `User` (trait `BumpsAvailabilityVersion`) te pri spremanju postavki. Promjene pivota (dodjele usluga) vide se nakon isteka TTL-a od 60 s.
- Neaktivni korisnici nemaju slotove ni interno. Za javni booking usluga i lokacija moraju biti aktivne, a usluga i otvorena za online naručivanje.

## Trajanje termina
Zadano trajanje termina je `duration_minutes` usluge. Osoblje ga može promijeniti ručno (zahtjev korisnika 17.12.2026.); primjer je "Prvo savjetovanje" od 90 minuta za koje se očekuje 40.
- **Ručni unos:** polje "Trajanje (min)", 5–720; prazno znači trajanje usluge. Slobodni počeci se računaju s tim trajanjem: `slots(..., durationMinutes:)`, `isSlotFree(..., durationMinutes:)`. Online rezervacija uvijek koristi trajanje usluge.
- **Naknadno:** "Promijeni kraj" (`App\Actions\Appointments\ChangeAppointmentEnd`) za statuse `pending_verification`, `booked`, `patient_confirmed` i `arrived`. Kraj mora biti nakon početka, isti dan. Postavlja `ends_at` i `blocked_until` (= kraj + pauza poslije).
  - Kraći termin odmah oslobađa ostatak i nikad ne traži potvrdu.
  - Duži termin se provjerava kao premještanje (transakcija, lock, `AvailabilityService`). Ako vrijeme nije slobodno, traži kućicu i dobiva `outside_policy = 1`.
  - Početak, status i mailovi se ne mijenjaju.
- Trajanje termina je `ends_at − starts_at` (`Appointment::durationMinutes()`). Premještanje i vraćanje otkazanog termina ga zadržavaju i provjeravaju slobodno vrijeme s njim. `{trajanje}` u mailovima je trajanje termina.

## Zatvaranje s postojećim terminima
Neradno vrijeme (`closed`) nikad samo ne mijenja postojeće termine (zahtjev korisnika 05.12.2026.). `App\Services\Availability\ClosureConflicts` nalazi termine koji još dolaze, a padaju u zatvoreno vrijeme: status `booked`, `patient_confirmed` ili `pending_verification` s važećim linkom; korisnik i lokacija iznimke (prazno = svi); cijeli dan ili preklapanje sa satima iznimke na svakom zatvorenom danu.
- Forma iznimke ih prikazuje uživo (upozorenje s popisom, najviše 10).
- Nakon spremanja: trajna obavijest s gumbom **"Riješi termine"**; isti gumb ("Riješi termine (N)") je na stranici iznimke dok ih ima.
- "Riješi termine" otvara Termine s filterom "U neradnom vremenu" (`filters[closure][exception]=ID`): tamo ih se skupno prebacuje ("Promijeni djelatnika"), otkazuje ("Otkaži", razlog + mail pacijentima) ili pojedinačno premješta. Riješeni nestaju s popisa.
- Uvoz blagdana (`holidays:sync`) ne javlja ništa.

## Dodjela korisnika (javni booking)
Pacijent ne bira korisnika. Kad je više korisnika slobodno za isti slot, `App\Services\Availability\StaffAssigner` ih slaže prema postavci `staff_assignment`:
- `previous_staff` (zadano, odluka 22): prvo djelatnici kod kojih je pacijent stvarno bio (status `arrived`/`completed`), najnoviji posjet prvi; zatim ostali po `least_busy`. Vrijedi za prepoznatog pacijenta (email/telefon + datum rođenja); ako "njegov" djelatnik u tom terminu nije slobodan, dobiva ga netko drugi.
- `least_busy`: najmanje termina taj dan; kod izjednačenja najmanji broj termina u tjednu, zatim najmanji `id`.

## Kreiranje bez dvostrukih rezervacija
`CreateAppointment`:
1. `DB::transaction`.
2. `User::whereKey($userId)->lockForUpdate()->first()` — serijalizira upise za tog korisnika.
3. Ponovna provjera: `AvailabilityService::isSlotFree($user, $location, $service, $start, enforcePolicy: $isPublic)`.
4. Insert termina s izračunatim `blocked_from/until`.
5. Ako provjera padne: javno → `SlotTakenException` (UI nudi druge termine); admin → potrebna potvrda `force` i `outside_policy = 1`.

`MoveAppointment` radi isto, uz isključenje samog termina iz zauzetosti.

Isti lock uzima i `transitionTo(Booked)` kad ponovno zauzima vrijeme: kod "Vrati termin" (`cancelled`) i kod ručne potvrde "Potvrdi rezervaciju" (`pending_verification`/`expired`). Zato online rezervacija u isto vrijeme ne može uzeti oslobođeni termin.

Implementacija:
- `CreateAppointment` vraća `CreatedAppointment`, koji nosi termin i plain tokene za linkove; u bazi su samo hashevi (`App\Support\Token`).
- Online: kandidati se poredaju preko `StaffAssigner` (`least_busy`) i pokušavaju redom, svaki u svojoj transakciji s lockom. Ako je prvoga u međuvremenu netko zauzeo, dobiva ga sljedeći slobodni. Tek kad nitko nije slobodan, baca se `SlotTakenException`.
- Admin: `user` je obavezan, pravila se ne primjenjuju, a `force` u zauzeti ili neradni slot postavlja `outside_policy = 1`.
- `MoveAppointment` premješta samo `booked` i `patient_confirmed`.
- Eventi za mailove (Faza 6): `AppointmentCreated` (nosi plain manage token; `notifyPatient` samo za ručni unos s "Pošalji potvrdu") i `AppointmentMoved` (`previousStart`, `notifyPatient`).

## Blagdani
`php artisan holidays:sync {year?} {--next-year}` (bez argumenta: tekuća godina). Logika je u `App\Actions\Schedules\SyncHolidays`; isto poziva gumb "Uvezi blagdane za godinu" u adminu. Uvoze se samo službeni blagdani (`Holiday::TYPE_OFFICIAL`).
- Yasumi provider `Croatia`, lokalizacija `hr_HR`.
- Za svaki blagdan upsert `schedule_exceptions` (`user_id = null`, `location_id = null`, `type = closed`, `source = holiday`, `reason = naziv`).
- Idempotentno (ključ: `source + date_from`). Ne dira ručne iznimke. Ako je blagdan ručno obrisan, ne vraća ga (pamti se u `deleted_at`).
- Scheduler pokreće sync za sljedeću godinu 1. studenog. Popis treba ručno provjeriti (vidi `odrzavanje/06-periodicni-zadaci.md`).

## Čišćenje starih iznimki
Blagdani i iznimke koji su završili prije više od 2 godine (`config/booking.php` → `schedule_exceptions_keep_years`) trajno se brišu 1. u mjesecu (`model:prune` za `ScheduleException`, `MassPrunable`; i soft-obrisani). Na termine ne utječu; noviji ostaju kao povijest. Popis u adminu ionako zadano prikazuje samo trenutne i buduće (filter).

## Dijagnostika
`php artisan booking:diagnose --service= --location= --date= [--user=]` ispisuje za svaki korak algoritma što je oduzeto i zašto (prekidač, nema rasporeda, iznimka, zauzeto, pravilo najave). Ovo je prvi alat kod prijave "nema termina".
