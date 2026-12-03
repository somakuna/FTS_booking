# Održavanje 05 — Rješavanje problema

## "Pacijent ne vidi slobodne termine"
Prvo: `php artisan booking:diagnose --service=SLUG --location=SLUG --date=2026-12-15`
Ručna provjera po redu:
1. Globalni prekidač / pauza (Opće postavke).
2. Prekidač lokacije i korisnika (i datumi pauze).
3. Korisnik `is_active`, ima uslugu; lokacija ima uslugu.
4. Raspored za taj dan u tjednu, na toj lokaciji, s valjanim periodom.
5. Iznimke: blagdan, godišnji, zatvorena lokacija.
6. Pravila: minimalna najava (npr. 24 h), maksimalni horizont, override na usluzi.
7. Trajanje + bufferi veći od slobodnog intervala.
8. Sve zauzeto (uključujući `pending_verification` koji još nisu istekli).

## "Mailovi ne stižu"
1. Admin → Mail log: postoji li zapis? Status?
   - nema zapisa → event/predložak: je li predložak za taj event aktivan?
   - `queued` dugo → queue ne radi → korak 2
   - `failed` → pogledaj `error` → korak 3
2. Cron: Plesk → Scheduled Tasks → zadnje pokretanje; `php artisan schedule:list`; `php artisan queue:failed`.
3. SMTP: krivi podaci, blokiran račun, limit providera. Testni mail iz admina.
4. Stiže u spam → `03-mail.md` (SPF/DKIM/DMARC, mail-tester).

## "Podsjetnik nije poslan"
- Termin u statusu `booked`/`patient_confirmed`? Otkazani ne dobivaju podsjetnik.
- Termin kreiran nakon trenutka podsjetnika (npr. unesen danas za sutra, podsjetnik 48 h) — namjerno se ne šalje.
- Zapis u `sent_reminders` postoji → poslan je; provjeri Mail log.

## "Greška pri sigurnosnoj provjeri" na javnoj formi
Turnstile vraća `internal-error` kad server ne može doći do `challenges.cloudflare.com`.
- Lokalno (XAMPP): PHP nema CA certifikate → `cURL error 60`. U `php.ini` postavi `curl.cainfo` i `openssl.cafile` na `D:\xampp\apache\bin\curl-ca-bundle.crt` i ponovno pokreni server.
- Na serveru: provjeri izlazni HTTPS (firewall) i `php artisan tinker` → `Http::get('https://challenges.cloudflare.com')`.
- `invalid-input-secret` / "nije ispravno postavljena": krivi `TURNSTILE_SECRET_KEY` ili ključ nije za tu domenu (Cloudflare → Turnstile → Hostname).

## Greška 500
```bash
tail -n 100 storage/logs/laravel-$(date +%F).log
$PHP artisan optimize:clear && $PHP artisan optimize
```
Česti uzroci: prava na `storage/`, nedostaje PHP ekstenzija (`sodium`, `intl`), `.env` promijenjen bez `optimize`.

## `The MAC is invalid` / `DecryptException` / nečitljiva imena pacijenata
Pogrešan `APP_KEY` ili `CIPHERSWEET_KEY` (npr. nakon restorea ili novog `.env`). **Ne generiraj nove ključeve** — vrati prave iz password managera (`04-backup-i-kljucevi.md`).

## Pretraga pacijenta ne nalazi postojećeg
- Upit kraći od 3 znaka po riječi se ignorira.
- Traži se prefiks, ne "sadrži" ("rvat" ne nalazi "Horvat").
- "dj" ≠ "đ": "Đurđević" se nalazi s "dur" ili "đur".
- Ako ni točno ime ne radi nakon promjene transformacija u kodu: blind indexi su stari → pokreni re-indeksiranje (`php artisan patients:reindex`).

## Dvostruka rezervacija istog termina
Ne bi se smjela dogoditi (lock u `CreateAppointment`). Ako se dogodi: provjeri `outside_policy` (admin je mogao svjesno unijeti preklapanje) i activity log tko je unio. Ako nije admin — bug, dodaj test u `docs/11-testovi.md`.

## Pogrešni blagdani / radni dan označen kao neradni
Admin → Neradni dani: uredi ili obriši zapis (`source = holiday`). Sync ga neće vratiti.

## Sporost
- `availableDays` cache radi? (`CACHE_STORE`)
- Indeksi na `appointments` (`03-model-podataka.md`).
- Veliki `activity_log` → `activitylog:clean`.
