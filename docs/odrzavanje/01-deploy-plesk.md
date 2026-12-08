# Održavanje 01 — Deploy na Plesk

## Preduvjeti
- Domena/poddomena u Plesku, SSL (Let's Encrypt, auto-renew uključen), DNS na Cloudflareu.
  Zapis za web **"DNS only" (siva oblačica)**: rate limiti rade po IP adresi, a aplikacija (još) ne vjeruje Cloudflareovom proxyju (`00-produkcija-korak-po-korak.md` → Otvoreno).
- PHP 8.4 (FPM; minimum 8.3) s ekstenzijama: `intl`, `sodium`, `mbstring`, `pdo_mysql`, `bcmath`, `zip`, `gd`, `fileinfo`, `curl`, `openssl`.
  `sodium` je obavezan za CipherSweet.
- Baza (MariaDB/MySQL) i korisnik kreirani u Plesku.
- SSH pristup za korisnika domene.
- Composer: `/opt/plesk/php/8.x/bin/php /usr/lib/plesk-9.0/composer.phar` ili Composer iz Laravel Toolkita.

PHP binarna putanja u ovom dokumentu: `PHP=/opt/plesk/php/8.4/bin/php` (prilagodi verziji).

## Postavke hostinga
- **Document root:** `httpdocs/public`.
- PHP postavke: `memory_limit 256M`, `max_execution_time 60`, `upload_max_filesize` barem 2M (jedini upload je logo u Općim postavkama, do 1 MB).
- Uključi "Permanent SEO-safe 301 redirect from HTTP to HTTPS".

## Prvi deploy
```bash
cd /var/www/vhosts/DOMENA/httpdocs
ls -A                     # Plesk ovdje stavlja zadane datoteke (index.html, favicon…): obriši ih, clone traži praznu mapu
git clone https://github.com/somakuna/FTS_booking.git .
$PHP composer.phar install --no-dev --optimize-autoloader   # objavi i Filament/kalendar assete (filament:upgrade)
npm ci && npm run build                                      # ili lokalno, vidi Frontend
cp .env.example .env
$PHP artisan key:generate
$PHP artisan ciphersweet:generate-key   # upiši u .env kao CIPHERSWEET_KEY
$PHP artisan migrate --force   # upisuje i zadane predloške mailova i postavke
$PHP artisan holidays:sync $(date +%Y)
$PHP artisan holidays:sync $(( $(date +%Y) + 1 ))
$PHP artisan make:filament-user   # interaktivno; u Plesk Laravel Toolkitu ne radi, vidi ispod
$PHP artisan storage:link   # logo ustanove (storage/app/public/branding)
$PHP artisan optimize
$PHP artisan filament:optimize
$PHP artisan app:check-production   # mora završiti bez GREŠKA redaka
```
**Odmah** spremi `APP_KEY` i `CIPHERSWEET_KEY` u password manager (`04-backup-i-kljucevi.md`).

**Prvi korisnik iz Plesk Laravel Toolkita (Artisan bez terminala):** interaktivna pitanja tamo ne rade, pa sve ide kao opcije:
```
make:filament-user --name="Ime Prezime" --email=ime@DOMENA --password="PrivremenaLozinka123" --panel=admin
```
Lozinka ostaje u povijesti naredbi (Plesk ili shell), zato je privremena: odmah nakon prijave promijeni je u Profilu. Ostalo osoblje dodaje se u adminu (Osoblje).

## Frontend (`public/build`)
Javna stranica i admin tema (`resources/css/filament/admin/theme.css`) se grade Viteom. `public/build` **nije u Gitu**, pa se gradi kod svakog deploya: Tailwind generira CSS iz klasa u Blade datotekama, i svaka promjena predloška može promijeniti CSS. Ako `public/build/manifest.json` nedostaje ili je star, stranice javljaju grešku 500 (*Unable to locate file in Vite manifest*).

- **Preporuka: Node na serveru** (Node 22.12+ ili 20.19+, zbog Vite 8). U deploy skripti: `npm ci && npm run build`. Putanja je npr. `/opt/plesk/node/22/bin/npm`.
  U **Laravel Toolkitu**: NPM → install (s dev paketima: vite i tailwind su u `devDependencies`, bez `NODE_ENV=production`), zatim script `build`; u scenariju deploya oba koraka nakon `composer install`, prije `artisan up`.
- **Nikad** ne prenosi `node_modules` s Windowsa: Tailwind 4 i Vite koriste binarne datoteke za svaki sustav posebno.
- Greška `Cannot find native binding` / `Cannot find module '@rolldown/binding-linux-x64-gnu'`: Node je prestar ili neparna verzija (npr. 21.x), pa npm preskoči binarku zbog `engines`. Plesk → domena → Node.js → verzija 22.x ili 24.x, obriši `node_modules`, ponovno install i build. `package-lock.json` ne briši (binarke su u njemu).
- **Bez Nodea na serveru:** lokalno `npm ci && npm run build`, zatim prije `artisan up` prenesi mapu:
  ```bash
  scp -r public/build KORISNIK@SERVER:/var/www/vhosts/DOMENA/httpdocs/public/
  ```

Filamentovi i kalendarski asseti (`public/css/filament`, `public/js/filament`, `public/css/guava`, `public/js/guava`) također nisu u Gitu; objavljuje ih `composer install` (skripta `filament:upgrade`), ručno `$PHP artisan filament:assets`.

## .env (bitno)
```
APP_ENV=production
APP_DEBUG=false
APP_URL=https://DOMENA
APP_LOCALE=hr
LOG_CHANNEL=daily
LOG_LEVEL=warning
DB_*=…
QUEUE_CONNECTION=database
CACHE_STORE=database
SESSION_DRIVER=database
SESSION_SECURE_COOKIE=true
MAIL_MAILER=smtp
MAIL_SCHEME=smtp          # port 587 sa STARTTLS; za port 465 MAIL_SCHEME=smtps (MAIL_ENCRYPTION se više ne čita)
MAIL_HOST=… MAIL_PORT=587 MAIL_USERNAME=… MAIL_PASSWORD=…
MAIL_FROM_ADDRESS=noreply@DOMENA
MAIL_FROM_NAME="Farmakoterapijsko savjetovalište"
CIPHERSWEET_KEY=…
TURNSTILE_SITE_KEY=… TURNSTILE_SECRET_KEY=…
BACKUP_ARCHIVE_PASSWORD=…   # samo za ručni backup:run; redovni backup radi Plesk
```
Vremenska zona aplikacije je fiksno UTC u `config/app.php` (nema env varijable): baza čuva UTC, a prikaz i logika rasporeda koriste `Europe/Zagreb` eksplicitno.

Nakon svake promjene `.env`: `$PHP artisan optimize` (konfiguracija je keširana) i `$PHP artisan queue:restart`.

## Svaki sljedeći deploy
Kao deploy skripta u Plesk Git / Laravel Toolkitu, ili ručno:
```bash
cd /var/www/vhosts/DOMENA/httpdocs
$PHP artisan down --retry=30
git pull --ff-only
$PHP composer.phar install --no-dev --optimize-autoloader
npm ci && npm run build          # ili scp lokalno izgrađenog public/build (vidi Frontend)
$PHP artisan migrate --force
$PHP artisan optimize
$PHP artisan filament:optimize
$PHP artisan queue:restart
$PHP artisan up
$PHP artisan app:check-production
```
Prije migracije koja mijenja tablice `patients` ili `appointments` napravi ručni backup: `$PHP artisan backup:run --only-db`.

## Povratak na prethodnu verziju
```bash
$PHP artisan down
git checkout <prethodni-tag>
$PHP composer.phar install --no-dev --optimize-autoloader
npm ci && npm run build
# migrate:rollback samo ako je nova migracija reverzibilna i nije izgubila podatke
$PHP artisan optimize && $PHP artisan queue:restart && $PHP artisan up
```
Svaki produkcijski deploy taggiraj (`v1.2.0`).

## Prava na datotekama
Vlasnik je korisnik domene (Plesk). `storage/` i `bootstrap/cache/` moraju biti zapisivi. Nakon ručnih naredbi kao root: `chown -R KORISNIK:psacln storage bootstrap/cache`.

## Završna provjera
`$PHP artisan app:check-production` provjerava: `APP_ENV`, `APP_DEBUG`, HTTPS u `APP_URL`, `SESSION_SECURE_COOKIE`, razinu logiranja, dev pakete (Debugbar), keširanu konfiguraciju, `APP_KEY` i `CIPHERSWEET_KEY`, da se mail stvarno šalje i s prave adrese, prave (ne testne) Turnstile ključeve, lozinku za ručni backup, da queue nije zaglavljen, aktivnog korisnika i blagdane za tekuću godinu. Ispisuje samo je li nešto postavljeno, nikad vrijednosti. Izlazni kod 1 ako postoji ijedna GREŠKA.
