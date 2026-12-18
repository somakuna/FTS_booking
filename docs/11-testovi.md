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

## Trajanje termina
- Skraćeni potvrđeni termin od 90 na 40 min oslobađa ostatak i zadržava status. Produženje preko zauzetog traži kućicu (→ `outside_policy`), skraćenje nikad. Kraj prije početka ili sljedeći dan se odbija, kao i otkazan termin.
- Ručni unos s kraćim trajanjem nudi početke u koje stane samo ono; online uvijek trajanje usluge. Premještanje i vraćanje zadržavaju trajanje; `{trajanje}` ga prikazuje.
- Admin: "Promijeni kraj" (popunjeno, validacija, kućica, sakriven za otkazan termin) i povlačenje donjeg ruba u kalendaru (potvrda u prozoru, zaključano za završen termin).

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
- Novi redovi u varijablama (npr. "Što ponijeti") ostaju novi redovi, i s Windows prijelomima; naslov nikad.

## Admin: kalendari, iznimke, pacijenti
- Zatvoreno vrijeme: blagdan u svim stupcima, osobni godišnji samo u stupcu te osobe (na Kalendaru – lokacije ne), zatvorena lokacija u svom stupcu; preklapanja u istom stupcu su jedan blok s oba razloga.
- Bilješka dana: šifrirana, u svakom stupcu, escapeana; krivi datum → 404; nikad u ICS pretplati.
- Iznimka za više korisnika: jedna po osobi, neodabrani ostaje slobodan (AvailabilityService).
- Datum rođenja upisom: oblici upisa, nevaljan datum, raspon 01.01.1900.–danas.
- Zvonce za "Potvrdio dolazak" / otkazivanje: samo dodijeljenom djelatniku kad klikne netko drugi (i grupno, po terminu); ne za vlastiti klik, link pacijenta, "Vrati na …" ni neaktivne; bez imena pacijenta i razloga.
- Usluga "samo osoblje" (`StaffOnlyServiceTest`): nema je u javnom wizardu (ni lokacije koja ima samo takve), nema javnih slotova i online `CreateAppointment` baca `SlotTakenException`; ručni unos radi, neaktivna usluga se ne može upisati; prekidač u formi onemogućen dok je usluga neaktivna.
- Zvonce za promjene drugih (`StaffBellTest`): ručni upis (ne vlastiti ni online), premještanje, novi kraj, otkazivanje i vraćanje s točnim tekstom; promjena djelatnika zvoni novom i starom; grupna promjena jednu zbirnu po osobi (jedan termin = obična), ne neaktivnima; ništa za vlastite promjene, bez prijave ni spremanje bez promjene; premješteni termin odmah ima novog djelatnika u relaciji.

## Blagdani
- `holidays:sync 2027` je idempotentan i ne vraća ručno obrisan blagdan.

## Pokretanje na MariaDB-u
Zadano se testovi vrte na SQLiteu (`phpunit.xml`). Prije većih promjena upita ih pokreni i na MariaDB-u (env ima prednost pred `phpunit.xml`):
```bash
DB_CONNECTION=mysql DB_DATABASE=fts_booking_test DB_USERNAME=root DB_PASSWORD= php vendor/bin/pest
```

## Ručno testiranje na lokalnom test serveru
Odvojena baza `fts_booking_e2e`, da ručno testiranje ne dira razvojnu bazu. (Privremena e2e skripta i demo seederi obrisani su 03.12.2026.; u git povijesti do commita `dbc37cb`.)
1. Prazna baza: `DB_DATABASE=fts_booking_e2e php artisan migrate:fresh --force`, zatim `holidays:sync` za tekuću i sljedeću godinu i prvi korisnik (`make:filament-user`).
2. Server (iz mape `public`): env `DB_DATABASE=fts_booking_e2e QUEUE_CONNECTION=sync MAIL_MAILER=log MAIL_LOG_CHANNEL=daily SESSION_DRIVER=file CACHE_STORE=file` + Cloudflare testni Turnstile ključevi (`1x00000000000000000000AA` / `1x0000000000000000000000000000000AA`), `php -S 127.0.0.1:8123 ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php`. Prije pokretanja provjeri da na portu već ne sluša stari server (`netstat -ano | findstr :8123`): na Windowsu mogu raditi dva odjednom i zahtjevi se izmjenjuju.
3. Mailovi se ne šalju nego pišu u `storage/logs/laravel-RRRR-MM-DD.log` (ne `laravel.log`). Link za potvrdu rezervacije: zadnji pogodak za `/potvrda/`.
4. Limit rezervacija (5/h po IP-u) očisti s `DB_DATABASE=fts_booking_e2e CACHE_STORE=file php artisan cache:clear`.
