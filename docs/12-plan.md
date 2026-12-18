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
- [x] email_templates, seeder zadanih predložaka
- [x] `TemplateResolver`, `TemplateRenderer` + testovi
- [x] `AppointmentMailer`, mail_logs, `.ics`
- [x] `booking:send-reminders`, `booking:daily-agenda`
- [x] Admin editor s pregledom i testnim slanjem

## Faza 7 — Dovršetak koda (prije produkcije)
Odluka korisnika (03.12.2026.): prvo se dovršava sve što ne traži server, domenu ni SMTP; produkcija i stvarno slanje mailova idu na kraj (Faza 8).
- [x] `patients:purge-expired`, `patients:reindex`, `app:reencrypt`
- [x] Sigurnost u kodu (prolaz kroz `10-sigurnost-gdpr.md`): sigurnosna zaglavlja i CSP, login rate limit, pravila lozinki
- [x] Tjedni raspored po djelatniku odjednom (zahtjev korisnika 03.12.2026.)
- [x] Obavijesti osoblju: spominjanje u komentaru → zvonce u adminu (odluka 21)
- [x] Zvonce za novu online rezervaciju (zahtjev korisnika 03.12.2026.)
- [x] Legenda kalendara iznad kalendara; glavna boja smaragdna (emerald) umjesto cyan (zahtjev korisnika 03.12.2026.)
- [x] Padeži u gumbima i naslovima ("Dodaj lokaciju"), kompaktni bočni izbornik (zahtjev korisnika 03.12.2026.)
- [x] Kalendar: lokacija na terminima, radno vrijeme kao pozadina, lokacija kao bedž u popisima (zahtjev korisnika 04.12.2026.)
- [x] Pretplata na kalendar za mobitel, ICS link bez podataka o pacijentu (zahtjev korisnika 04.12.2026., opcija 1)
- [x] Ručna potvrda online rezervacije u adminu (i nakon isteka linka), zahtjev korisnika 04.12.2026.
- [x] "Dodaj u kalendar" (.ics) na stranici "Vaš termin", zahtjev korisnika 05.12.2026.
- [x] Novo osoblje: sve obavijesti mailom zadano isključene, zahtjev korisnika 05.12.2026.
- [x] Komentari uvijek vidljivi ispod podataka termina i pacijenta (ne u tabu), zahtjev korisnika 05.12.2026.
- [x] Drugačiji kontakt iz online rezervacije čeka na pacijentu (tag, "Provjeri kontakt"), zahtjev korisnika 05.12.2026.
- [x] Zatvaranje dana s postojećim terminima: upozorenje, "Riješi termine", skupno otkazivanje, zahtjev korisnika 05.12.2026.
- [x] Drag & drop / Premjesti: lokacija prati raspored novog djelatnika, zahtjev korisnika 05.12.2026.
- [x] Kalendari bez dupliciranih upita; "Vrati na …" za slučajni Došao/Završen/Nije došao, zahtjev korisnika 06.12.2026.
- [x] Potvrda dolaska preko linka tek N h prije termina (Opće postavke, zadano 48 h) i naglašena u mailovima (`{potvrda_dolaska}`) i na stranici termina; Kalendar – lokacije; dnevni limit usluge po djelatniku; vrijeme iz popisa umjesto TimePickera; Moj kalendar ispod Moj dan, kalendari pune širine; kartica s detaljima termina (bedževi) na prelazak mišem — zahtjev korisnika 11.12.2026.
- [x] Tab preskače upitnike, datum rođenja se upisuje; brisanje taga i promjena "Vrijedi za" dok nije korišten; Kalendar – lokacije otvara tjedan; jasniji tekst o potvrdi dolaska; iznimka za više korisnika odjednom; dodatna polja neobavezna u ručnom unosu (napisano) — zahtjev korisnika 14.12.2026.
- [x] Kalendari: zatvoreno vrijeme šrafirano, bilješka dana, skrivanje vikenda na profilu, kartica bez dodatnih polja; novi redovi u mail varijablama — zahtjev korisnika 14.12.2026.
- [x] Preklopljena zatvaranja kao jedan blok, nepročitane obavijesti podebljane, gumb "Natrag na početnu" na profilu — zahtjev korisnika 14.12.2026.
- [x] Ispravak: uređivanje i brisanje komentara nije otvaralo prozor (nedostajao spremnik za modale) — 14.12.2026.
- [x] Zvonce djelatniku kad netko drugi označi "Potvrdio dolazak" ili otkaže njegov termin — zahtjev korisnika 17.12.2026.
- [x] Ručni kraj termina: trajanje u ručnom unosu, "Promijeni kraj" i povlačenje ruba u kalendaru; kraći termin oslobađa ostatak — zahtjev korisnika 17.12.2026.
- [x] Zvonce djelatniku i za ručni upis, premještanje, promjenu djelatnika (zbirno kod grupne), kraja i vraćanje termina koje napravi netko drugi; tekst kratkih termina ostaje u polju kalendara — zahtjev korisnika 18.12.2026.
- [x] Usluga "samo osoblje": prekidač "Online naručivanje" uz "Aktivna" (migracija `online_booking_enabled`) — zahtjev korisnika 18.12.2026.
- [ ] Ostale obavijesti iz prijedloga 9 (otkazivanje od pacijenta, web push) — po dogovoru

## Faza 8 — Produkcija (na kraju; traži domenu, SMTP providera i pristup serveru)
- [ ] Deploy na Plesk: redoslijed u `odrzavanje/00-produkcija-korak-po-korak.md`, naredbe u `odrzavanje/01-deploy-plesk.md`
- [ ] Cron i queue
- [ ] Domena, SMTP, mail DNS (SPF/DKIM/DMARC) i testno slanje stvarnih mailova
- [x] Ručni backup baze u kodu: šifrirana arhiva bez sesija/cachea (lokalno isprobano); redovni backup radi Plesk (odluka 24)
- [x] `app:check-production` (završna provjera postavki)
- [ ] Plesk inkrementalni backup na udaljeno spremište, `.env` isključen + prvi testni restore
- [ ] Ključevi pohranjeni izvan servera
- [ ] Završna provjera produkcijskih postavki (`APP_DEBUG=false`, HTTPS, `SESSION_SECURE_COOKIE`)
