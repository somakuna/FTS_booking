# 12 — Plan rada

Označi `[x]` kad je stavka gotova i testirana. Redoslijed je bitan.

## Faza 0 — Postavljanje
- [x] Laravel projekt, Pest, Pint, `lang/hr`, timezone `Europe/Zagreb`, DB u UTC
- [x] Filament panel `/admin`, login, hrvatski prijevodi
- [x] Paketi iz `02-stack.md`, CipherSweet ključ
- [x] CI (testovi + Pint) na push

## Faza 1 — Osnovni podaci
- [x] Migracije i modeli: users, locations, services (+ pivoti), work_schedules, schedule_exceptions
- [x] Settings klase (`BookingSettings`, `ClinicSettings`)
- [x] Filament: Lokacije, Usluge, Osoblje, Raspored (s validacijom preklapanja), Iznimke, Opće postavke
- [x] `holidays:sync` + gumb u adminu
- [x] Activity log na svim modelima (trait `LogsChanges`; novi modeli ga moraju koristiti)

## Faza 2 — Dostupnost
- [x] `IntervalSet` + testovi
- [x] `BookingPolicy`, `OnlineBookingGate` + testovi
- [x] `AvailabilityService` (slotovi, `availableDays`, `isSlotFree`) + testovi (uz migracije `appointments` i `patients`, enum `AppointmentStatus`)
- [x] `booking:diagnose`

## Faza 3 — Pacijenti i termini
- [x] patients s CipherSweetom, transformacije, `PatientSearch`, `DuplicateFinder` + testovi
- [x] appointments, `AppointmentStatus`, `transitionTo` + testovi
- [x] `CreateAppointment`, `MoveAppointment`, `CancelAppointment` + testovi
- [x] booking_fields + snapshot u `custom_fields`
- [x] comments, tagovi (s bojom)

## Faza 4 — Admin pregledi
- [x] Ručni unos termina (autocomplete, slotovi, ručno vrijeme)
- [x] Kalendar po resursima, mjesečni, Moj kalendar (drag & drop)
- [x] Agenda + ispis
- [x] Termini (tablica, akcije, export CSV)
- [x] Pacijenti (pretraga, detalji, spajanje, duplikati, GDPR izvoz/anonimizacija)
- [x] Moj dan (dashboard)

## Faza 5 — Javni booking
- [x] BookingWizard (koraci 1–6), Turnstile, rate limit, honeypot
- [x] Verifikacija, `booking:expire-pending`
- [x] Stranica upravljanja terminom (potvrda / otkazivanje)
- [x] Prikaz prekidača i poruka

## Faza 6 — Emailovi
- [ ] email_templates, seeder zadanih predložaka
- [ ] `TemplateResolver`, `TemplateRenderer` + testovi
- [ ] `AppointmentMailer`, mail_logs, `.ics`
- [ ] `booking:send-reminders`, `booking:daily-agenda`
- [ ] Admin editor s pregledom i testnim slanjem

## Faza 7 — Produkcija
- [ ] Deploy na Plesk (`odrzavanje/01-deploy-plesk.md`)
- [ ] Cron i queue, mail DNS (SPF/DKIM/DMARC)
- [ ] Backup + prvi testni restore
- [ ] `patients:purge-expired`, `patients:reindex`, `app:reencrypt`
- [ ] Ključevi pohranjeni izvan servera
- [ ] Prolaz kroz `10-sigurnost-gdpr.md`
