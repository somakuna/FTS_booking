# Održavanje 00 — Puštanje u produkciju, korak po korak

Redoslijed za prvo puštanje. Detalji su u ostalim datotekama u `odrzavanje/`; ovdje je samo što, kojim redom i kako provjeriti.
Svaki korak završava provjerom. Ne prelazi na sljedeći dok provjera ne prođe.

## 0. Pripremi prije servera
- [ ] **Password manager** (Bitwarden/Vaultwarden) sa zapisom "FTS booking produkcija". Tu idu svi ključevi i lozinke iz ovog vodiča.
- [ ] **Domena ili poddomena** za aplikaciju, npr. `naruci.DOMENA`.
- [ ] **SMTP provider** s EU podatkovnim centrom (Brevo, Mailgun EU, Postmark). Potpiši DPA (`03-mail.md`).
- [ ] **Cloudflare Turnstile:** Cloudflare → Turnstile → Add widget, hostname = domena aplikacije. Zapiši site key i secret key.
- [ ] **Adresa pošiljatelja** na domeni ustanove, npr. `noreply@DOMENA`, i adresa za odgovore pacijenata.
- [ ] **Tekst politike privatnosti** objavljen na webu ustanove (URL ide u Opće postavke).

## 1. Plesk: hosting
Detalji: `01-deploy-plesk.md` → Preduvjeti, Postavke hostinga.
- [ ] Domena kreirana, **document root `httpdocs/public`**.
- [ ] PHP 8.4 (FPM) s ekstenzijama `intl`, `sodium`, `mbstring`, `pdo_mysql`, `bcmath`, `zip`, `gd`, `fileinfo`, `curl`, `openssl`.
- [ ] SSL Let's Encrypt s auto-renew, uključen 301 redirect na HTTPS.
- [ ] Baza i korisnik baze kreirani (lozinka u password manager).
- [ ] SSH pristup za korisnika domene (ključem, ne lozinkom).
- [ ] Node.js **22.12+ ili 24.x** (Plesk Node.js ekstenzija; 21.x ne radi) za izgradnju CSS-a. Ako ga nema, gradi se lokalno (`01-deploy-plesk.md` → Frontend).

**Provjera:** `ssh KORISNIK@SERVER` radi; `$PHP -m` ispisuje sve ekstenzije gore.

## 2. DNS
- [ ] A/AAAA zapis domene aplikacije prema serveru, na Cloudflareu kao **"DNS only" (siva oblačica)**.
  Razlog: aplikacija ograničava broj zahtjeva po IP adresi (rezervacije, linkovi, prijava). Iza Cloudflare proxyja svi bi posjetitelji dijelili nekoliko Cloudflareovih IP adresa i blokirali jedni druge. Proxy traži izmjenu koda (popis Cloudflareovih adresa kao pouzdanih proxyja), vidi "Otvoreno" na dnu.
- [ ] Mail zapisi (SPF, DKIM, DMARC) prema `03-mail.md`. Mogu odmah; provider ih ionako mora vidjeti prije slanja.

**Provjera:** `https://DOMENA` otvara Pleskovu zadanu stranicu s valjanim certifikatom.

## 3. Kod, `.env`, ključevi
Naredbe: `01-deploy-plesk.md` → Prvi deploy.
- [ ] `git clone`, `composer install --no-dev`, izgradnja frontenda.
- [ ] `.env` prema `01-deploy-plesk.md` → .env. Mail još može ostati na `MAIL_MAILER=array` dok provider nije spreman.
- [ ] `key:generate` i `ciphersweet:generate-key`.
- [ ] **Odmah** spremi `APP_KEY`, `CIPHERSWEET_KEY` i `BACKUP_ARCHIVE_PASSWORD` u password manager i na papir (`04-backup-i-kljucevi.md`). Bez `CIPHERSWEET_KEY` podaci o pacijentima su trajno izgubljeni.
- [ ] `migrate --force`, `holidays:sync` za ovu i sljedeću godinu, `make:filament-user`, `storage:link`, `optimize`, `filament:optimize`.

**Provjera:** `https://DOMENA/up` vraća zeleni "Application up"; `https://DOMENA/admin` nudi prijavu i izgleda isto kao lokalno (stilovi učitani).

## 4. Cron
Detalji: `02-cron-i-queue.md`.
- [ ] Plesk → Scheduled Tasks: `schedule:run` svake minute, obavijest o greškama na tvoj mail.

**Provjera:** nakon 2 minute `$PHP artisan schedule:list` prikazuje zadatke, a `$PHP artisan queue:failed` je prazan.

## 5. Mail
Detalji: `03-mail.md`.
- [ ] Domena verificirana kod providera, DKIM zapisi prolaze.
- [ ] `.env`: `MAIL_*` prema `01-deploy-plesk.md`, zatim `$PHP artisan optimize` i `$PHP artisan queue:restart`.
- [ ] Admin → Predlošci mailova → otvori predložak → "Pošalji testni mail" na svoju adresu i na mail-tester.com.

**Provjera:** mail stiže u inbox (ne u spam), mail-tester ≥ 9/10, Admin → Mail log prikazuje `sent`.

## 6. Backup
Detalji: `04-backup-i-kljucevi.md`.
- [ ] Plesk Backup Manager: dnevno inkrementalno, tjedno puno, udaljeno spremište u EU, obavijest o grešci.
- [ ] `httpdocs/.env` isključen iz backupa.
- [ ] Prvi backup ručno pokrenut i uspješan.
- [ ] **Testni restore** baze u zasebnu bazu (ili lokalno s produkcijskim ključevima). Zapiši datum u dnevnik u `06-periodicni-zadaci.md`.

**Provjera:** u restoreanoj bazi otvoriš pacijenta i vidiš ime. Bez toga backup nije provjeren.

## 7. Postavljanje u adminu (prije otvaranja javnosti)
Migracija uključuje online rezervacije, pa ih prvo isključi.
- [ ] **Opće postavke** → Online rezervacija: isključi (poruka npr. "Online naručivanje uskoro.").
- [ ] **Opće postavke** → Podaci ustanove: naziv, telefon, email, web, URL politike privatnosti, logo, rok čuvanja podataka.
- [ ] **Opće postavke** → Pravila rezerviranja: korak termina, minimalna najava, otkazivanje, horizont, "Potvrda dolaska najranije" (zadano 48 h, uskladi s aktivnim podsjetnikom), vrijeme jutarnje agende.
- [ ] **Lokacije** (adrese, boje), **Usluge** (trajanje, bufferi, lokacije, po želji "Najviše dnevno po djelatniku").
- [ ] **Osoblje**: svi djelatnici s uslugama i bojama. Obavijesti mailom su zadano isključene; uključi samo tko želi.
- [ ] **Raspored** po djelatniku i lokaciji.
- [ ] **Neradni dani i iznimke**: provjeri uvezene blagdane, upiši poznate godišnje odmore.
- [ ] **Predlošci mailova**: pročitaj sve tekstove, ispravi kontakt i potpis.
- [ ] Svaki djelatnik: prijava, promjena lozinke, po želji pretplata na kalendar (Profil).

**Provjera:** `$PHP artisan booking:diagnose --service=SLUG --location=SLUG --date=YYYY-MM-DD` za nekoliko radnih dana pokazuje slobodne termine.

## 8. Završna provjera
- [ ] `$PHP artisan app:check-production`: nijedan redak `GREŠKA`; upozorenja pročitaj i riješi ili svjesno prihvati.
- [ ] **Probna rezervacija od početka do kraja**, sa svojim mailom (online rezervaciju nakratko uključi, pa opet isključi):
  1. javna stranica → usluga, lokacija, termin → Turnstile → stiže mail s linkom za potvrdu;
  2. klik na link → stiže mail o rezervaciji, termin je u adminu "Rezerviran";
  3. link "Vaš termin" → "Dodaj u kalendar" preuzima `.ics`;
  4. otkaži preko linka → mail o otkazivanju stiže, termin je u adminu "Otkazan".
- [ ] Probni pacijent: obriši ga u adminu (GDPR brisanje) da ne ostane u podacima.
- [ ] https://www.ssllabs.com/ssltest/ ocjena A; https://securityheaders.com ocjena A ili bolja.
- [ ] `APP_DEBUG=false`: nepostojeći URL (`https://DOMENA/nema`) prikazuje običnu 404 stranicu, ne Laravelov ekran s greškom.

## 9. Otvaranje
- [ ] Opće postavke → Online rezervacija: uključi.
- [ ] Taggiraj verziju: lokalno `git tag v1.0.0 && git push origin v1.0.0`.
- [ ] Link na booking s weba ustanove.
- [ ] Označi stavke Faze 8 u `docs/12-plan.md`.

## Prvi tjedan
- Svaki dan: Mail log (filtar `failed`), `$PHP artisan queue:failed`, `storage/logs/laravel-*.log`.
- Nakon 2–4 tjedna bez problema s mailom: DMARC na `p=quarantine` (`03-mail.md`).
- Dalje: `06-periodicni-zadaci.md`.

## Otvoreno
- **Cloudflare proxy (narančasta oblačica):** trenutno nije podržan, vidi korak 2. Ako se želi (zaštita od DDoS-a, skrivena IP adresa servera), treba dodati Cloudflareove IP raspone kao pouzdane proxyje u `bootstrap/app.php` (`trustProxies`) i test. Bez toga ne uključivati.
