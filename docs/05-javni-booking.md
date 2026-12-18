# 05 — Javni booking

Livewire komponenta `BookingWizard` na `/`. Samo hrvatski jezik u MVP-u.

## Koraci
1. **Lokacija** — aktivne lokacije s adresom i barem jednom uslugom za online naručivanje. Zatvorene (prekidač) prikazuju poruku.
2. **Usluga** — aktivne usluge dostupne na lokaciji s uključenim "Online naručivanje" (usluge "samo osoblje" se ne vide), s opisom i trajanjem.
3. **Datum** — mjesečni kalendar; omogućeni su samo dani s barem jednim slotom (`availableDays`).
4. **Vrijeme** — popis slobodnih početaka.
5. **Podaci** — ime, prezime, email, telefon, datum rođenja (obavezno; preglednikov kalendar `type="date"`, šalje `Y-m-d`), dodatna polja za uslugu, kućica privole (s linkom na politiku privatnosti), Turnstile.
6. **Provjerite email** — poruka da je poslan link za potvrdu rezervacije; prikazuje rok (`verification_ttl_minutes`).

Prije koraka 6 radi se ponovna provjera slota (`CreateAppointment`). Ako je slot u međuvremenu zauzet, korisnik se vraća na korak 4 s porukom.

## Pacijent pri online rezervaciji
- Traži se postojeći pacijent: (`email_idx` I `dob_idx`) ILI (`phone_idx` I `dob_idx`) → termin se veže na njega.
- Postojeći podaci pacijenta se **ne prepisuju** iz javne forme (sprječava preuzimanje tuđeg zapisa). Ako se kontakt razlikuje, novi kontakt čeka na **pacijentu** (šifrirana polja, tag `provjeri-kontakt`, komentar; akcija "Provjeri kontakt", `07-pacijenti.md`).
- Inače se kreira novi pacijent.
- Odgovor korisniku je **uvijek isti**, bez obzira postoji li pacijent (nema otkrivanja).

## Tokeni i linkovi
- Token = `bin2hex(random_bytes(32))`; u bazi samo `hash('sha256', $token)`.
- **Verifikacija:** `GET /potvrda/{token}` prikazuje termin i gumb "Potvrđujem rezervaciju" → `POST /potvrda/{token}` → ako vrijedi i nije istekao: status `booked`, `verified_at`, mail "Termin potvrđen" pacijentu, obavijest korisniku. Ako je istekao: poruka "Rezervacija je istekla, rezervirajte ponovno" + link na početnu.
- **Upravljanje:** `GET /termin/{token}` prikazuje datum, vrijeme, lokaciju (adresa, karta, upute), uslugu i status.
  - "Potvrđujem dolazak" → `patient_confirmed`, tek od `starts_at − confirm_window_hours` (Opće postavke → "Potvrda dolaska najranije", zadano 48 h kao "Podsjetnik 48 h", 0 = bilo kada), da nitko ne potvrđuje tjedan unaprijed. Ranije gumb nije ponuđen; istaknuta žuta obavijest "Važno: dolazak trebate potvrditi. dd.mm.yyyy. HH:mm poslat ćemo vam podsjetnik mailom. Dolazak potvrdite klikom na link u tom mailu." (dok je potvrda otvorena, ista obavijest traži klik na gumb), a `POST` ne mijenja status. "Dodaj u kalendar" i otkazivanje to ne diraju. Podsjetnik s linkom treba slati unutar tog razdoblja, npr. 24 h prije uz 48 h (zahtjev korisnika 11.12.2026.).
  - "Dodaj u kalendar" → `GET /termin/{token}/kalendar.ics`: isti .ics kao privitak maila (isti UID, pa ponovno dodavanje ažurira događaj), bez podataka o pacijentu; samo za `booked`/`patient_confirmed` koji još nije završio, inače 404.
  - "Otkazujem" → samo ako je `starts_at − now ≥ minCancelNotice`; inače poruka "Za otkazivanje nazovite {telefon_lokacije}".
  - Link vrijedi do `starts_at + 1 dan`; nakon toga prikazuje "Termin je prošao".
- Akcije su `POST` (CSRF), ne `GET`, da ih skeneri linkova u mailu ne aktiviraju.

## Zaštita od zloupotrebe
- Cloudflare Turnstile na koraku 5 (server-side provjera).
- Rate limit: 5 rezervacija na sat po IP-u; najviše 2 aktivna `pending_verification` termina po email blind indexu.
- `booking:expire-pending` svakih 5 minuta prebacuje istekle u `expired` i oslobađa slot.
- Honeypot polje.

## Implementacija (Faza 5)
- `App\Livewire\Booking\BookingWizard` (`/`, layout `resources/views/layouts/public.blade.php`, Tailwind iz `resources/css/app.css`). Svaki odabir (lokacija, usluga, dan, vrijeme) ponovno se provjerava na serveru; nedozvoljen → 404.
- Rezervacija: `App\Actions\Appointments\BookOnline` (pacijent preko `OnlinePatientResolver` + `CreateAppointment` u jednoj transakciji, pa zauzet slot ne ostavlja novog pacijenta). Drugačiji kontakt postojećeg pacijenta → `Patient::notePendingContact` (polja na čekanju, tag pacijenta) i šifrirani komentar na pacijentu (bez autora), samo kad je kontakt nov.
- Isti odgovor ("Provjerite email") i za honeypot, i za prekoračen limit od 2 nepotvrđene rezervacije po emailu. Limit po IP-u (5/h) prikazuje poruku.
- Turnstile je obavezan u produkciji; lokalno samo ako su ključevi postavljeni.
- Turnstile se iscrtava **eksplicitno** (`?render=explicit`, `bookingTurnstile()` u layoutu), jer korak 5 nastaje bez ponovnog učitavanja stranice pa ga automatsko iscrtavanje ne vidi. Token vrijedi jednom: provjerava se tek kad su sva ostala polja ispravna, a nakon neuspjeha widget dobiva event `turnstile-reset`.
- `chooseDate` provjerava dan prema njegovom mjesecu (ne prema prikazanom), pa brzi klik dok se mjesec mijenja ne javlja grešku.
- Breadcrumb: završeni koraci prikazuju odabir (lokacija, usluga, datum, vrijeme) i klikom vraćaju na taj korak (`goToStep`, samo unatrag, ne iz koraka 6); odabiri ostaju dok se ne promijene.
- Izgled: uvijek svijetla tema (`dark:` klase rade samo pod `.dark`, koja se ne postavlja) i osnovna veličina slova 18 px (`resources/css/app.css`).
- **Verifikacija ide preko gumba (POST)**, ne samim otvaranjem linka: skeneri linkova u mail klijentima otvaraju GET i inače bi sami potvrđivali (odluka 16). `App\Actions\Appointments\VerifyAppointment` izdaje **novi manage token** (hash za traženje + šifrirana kopija za linkove); mail `booked` link uzima iz `Appointment::manageUrl()`, a plain token ne ide u event (red poslova bi ga spremio); nakon potvrde preusmjerava na `/termin/{token}`.
- Linkovi: `App\Http\Controllers\AppointmentLinkController`, `throttle:30,1`, token mora biti 64 hex znaka, odgovori imaju `Cache-Control: no-store` i `Referrer-Policy: no-referrer` (token je u URL-u).
- `booking:expire-pending` (svakih 5 min) prebacuje istekle u `expired` (Actor::System).
- Mailovi: link za potvrdu iz eventa `AppointmentCreated` (`verificationToken`), sve ostalo vidi `08-emailovi.md` (listeneri rade nakon commita).

## Tekstovi
Svi tekstovi javne stranice su u `lang/hr/booking.php`. Pravni tekst privole i link na politiku privatnosti daje klijent (`ClinicSettings.privacy_policy_url`).
