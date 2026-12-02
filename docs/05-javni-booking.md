# 05 — Javni booking

Livewire komponenta `BookingWizard` na `/`. Samo hrvatski jezik u MVP-u.

## Koraci
1. **Lokacija** — aktivne lokacije s adresom. Zatvorene (prekidač) prikazuju poruku.
2. **Usluga** — usluge dostupne na lokaciji, s opisom i trajanjem.
3. **Datum** — mjesečni kalendar; omogućeni su samo dani s barem jednim slotom (`availableDays`).
4. **Vrijeme** — popis slobodnih početaka.
5. **Podaci** — ime, prezime, email, telefon, datum rođenja (obavezno), dodatna polja za uslugu, kućica privole (s linkom na politiku privatnosti), Turnstile.
6. **Provjerite email** — poruka da je poslan link za potvrdu rezervacije; prikazuje rok (`verification_ttl_minutes`).

Prije koraka 6 radi se ponovna provjera slota (`CreateAppointment`). Ako je slot u međuvremenu zauzet, korisnik se vraća na korak 4 s porukom.

## Pacijent pri online rezervaciji
- Traži se postojeći pacijent: (`email_idx` I `dob_idx`) ILI (`phone_idx` I `dob_idx`) → termin se veže na njega.
- Postojeći podaci pacijenta se **ne prepisuju** iz javne forme (sprječava preuzimanje tuđeg zapisa). Ako se kontakt razlikuje, termin dobiva interni komentar "Pacijent je pri rezervaciji naveo drugačiji kontakt" i tag `provjeri-kontakt`; novi kontakt ide u komentar (šifrirano).
- Inače se kreira novi pacijent.
- Odgovor korisniku je **uvijek isti**, bez obzira postoji li pacijent (nema otkrivanja).

## Tokeni i linkovi
- Token = `bin2hex(random_bytes(32))`; u bazi samo `hash('sha256', $token)`.
- **Verifikacija:** `GET /potvrda/{token}` → ako vrijedi i nije istekao: status `booked`, `verified_at`, mail "Termin potvrđen" pacijentu, obavijest korisniku. Ako je istekao: poruka "Rezervacija je istekla, rezervirajte ponovno" + link na početnu.
- **Upravljanje:** `GET /termin/{token}` prikazuje datum, vrijeme, lokaciju (adresa, karta, upute), uslugu i status.
  - "Potvrđujem dolazak" → `patient_confirmed`.
  - "Otkazujem" → samo ako je `starts_at − now ≥ minCancelNotice`; inače poruka "Za otkazivanje nazovite {telefon_lokacije}".
  - Link vrijedi do `starts_at + 1 dan`; nakon toga prikazuje "Termin je prošao".
- Akcije su `POST` (CSRF), ne `GET`, da ih skeneri linkova u mailu ne aktiviraju.

## Zaštita od zloupotrebe
- Cloudflare Turnstile na koraku 5 (server-side provjera).
- Rate limit: 5 rezervacija na sat po IP-u; najviše 2 aktivna `pending_verification` termina po email blind indexu.
- `booking:expire-pending` svakih 5 minuta prebacuje istekle u `expired` i oslobađa slot.
- Honeypot polje.

## Tekstovi
Svi tekstovi javne stranice su u `lang/hr/booking.php`. Pravni tekst privole i link na politiku privatnosti daje klijent (`ClinicSettings.privacy_policy_url`).
