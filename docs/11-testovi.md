# 11 — Obavezni testovi (Pest)

Vrijeme u testovima uvijek fiksirati (`$this->travelTo(...)`). Koristiti factoryje za sve modele.

## IntervalSet
- add/subtract/intersect, rubni slučajevi (dodir intervala, prazan skup), `fits`.

## AvailabilityService
- Osnovni raspored daje očekivane slotove (korak 15/30, poravnanje na sat).
- Usluga s bufferima: blokirani interval mora stati.
- Korisnik na dvije lokacije isti dan: slotovi samo na pravoj lokaciji; termin na lokaciji A blokira istog korisnika na B.
- Iznimke: blagdan (svi), lokacija zatvorena, korisnik na godišnjem, djelomični dan, `extra_open` subotom.
- Valjanost rasporeda (`valid_from/until`).
- Pravila: min. najava, max. horizont, override po usluzi.
- `pending_verification` blokira dok ne istekne, `cancelled`/`expired` ne blokiraju.
- Prijelaz na ljetno/zimsko računanje vremena (zadnja nedjelja ožujka/listopada).
- Prekidači: globalni, lokacija, korisnik, pauza s datumima i automatsko ukidanje.

## CreateAppointment / MoveAppointment
- Dvije istovremene rezervacije istog slota → jedna uspije (test s dva procesa ili simulacijom locka).
- Admin `force` izvan rasporeda postavlja `outside_policy`.
- Dodjela `least_busy`.

## Statusi
- Svi dozvoljeni prijelazi uspijevaju, svi ostali bacaju iznimku.
- Otkazivanje preko linka nakon roka je odbijeno.
- `no_show` prije `starts_at` je odbijen.

## Javni booking
- Cijeli flow do `booked` preko verifikacijskog linka.
- Istekli link → poruka, status `expired`.
- Postojeći pacijent (email + DOB) se veže, podaci se ne prepisuju.
- Odgovor je jednak za postojećeg i novog pacijenta.
- Rate limit i Turnstile (mock).

## Pacijenti
- Normalizacija: "Kovačić" → "kovacic"; "Đurđević" → "durdevic" (đ → d, ne "dj"; pretraga "djurdjevic" ga namjerno ne nalazi).
- Pretraga: "mar" nalazi Marka i Mariju; "marko horvat" = "horvat marko"; telefon u različitim formatima; email; DOB.
- Lažni pogoci blind indexa se filtriraju.
- Duplikati i spajanje.
- Anonimizacija briše PII i blind indexe.
- Activity log ne sadrži PII.

## Mailovi
- TemplateResolver specifičnost.
- TemplateRenderer escapea vrijednosti, ne izvršava Blade (`{{ 1+1 }}` ostaje tekst).
- Podsjetnik se šalje točno jednom; ne šalje se za otkazane; ne šalje se ako je termin kreiran nakon offseta.

## Blagdani
- `holidays:sync 2027` je idempotentan i ne vraća ručno obrisan blagdan.

## Pokretanje na MariaDB-u
Zadano se testovi vrte na SQLiteu (`phpunit.xml`). Prije većih promjena upita ih pokreni i na MariaDB-u (env ima prednost pred `phpunit.xml`):
```bash
DB_CONNECTION=mysql DB_DATABASE=fts_booking_test DB_USERNAME=root DB_PASSWORD= php vendor/bin/pest
```

## Privremeno: e2e u pregledniku (ukloniti nakon stabilizacije)
Zahtjev korisnika 03.12.2026. Datoteke za brisanje kad više ne trebaju: `tests/e2e/booking.e2e.cjs`, `database/seeders/DemoSeeder.php`, `database/seeders/DemoMoreSeeder.php`.
1. Testna baza: `DB_DATABASE=fts_booking_e2e php artisan migrate:fresh --seed --seeder=DemoSeeder` (prijava `demo@example.test` / `demo-lozinka-2026`); više podataka (~85 pacijenata, ~340 termina u svim statusima, komentari, tagovi): `QUEUE_CONNECTION=sync MAIL_MAILER=array DB_DATABASE=fts_booking_e2e php artisan db:seed --class=DemoMoreSeeder`.
2. Server (iz mape `public`): env `DB_DATABASE=fts_booking_e2e QUEUE_CONNECTION=sync MAIL_MAILER=log MAIL_LOG_CHANNEL=daily SESSION_DRIVER=file CACHE_STORE=file` + Cloudflare testni Turnstile ključevi (`1x00000000000000000000AA` / `1x0000000000000000000000000000000AA`), `php -S 127.0.0.1:8123 ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php`.
3. Prije svakog pokretanja očisti limit rezervacija (5/h po IP-u): `DB_DATABASE=fts_booking_e2e CACHE_STORE=file php artisan cache:clear`.
4. `PW_CORE=<put do playwright-core> BROWSER=<chromium/thorium.exe> node tests/e2e/booking.e2e.cjs` — prolazi cijelu rezervaciju (greške u formi, Turnstile, mail s linkom, potvrda, dolazak, otkazivanje, najava 48 h, mobitel) i admin stranice; ispisuje JS/CSP greške iz preglednika.

