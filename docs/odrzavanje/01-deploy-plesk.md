# Održavanje 01 — Deploy na Plesk

## Preduvjeti
- Domena/poddomena u Plesku, SSL (Let's Encrypt, auto-renew uključen), DNS na Cloudflareu.
- PHP 8.3+ (FPM) s ekstenzijama: `intl`, `sodium`, `mbstring`, `pdo_mysql`, `bcmath`, `zip`, `gd`.
  `sodium` je obavezan za CipherSweet.
- Baza (MariaDB/MySQL) i korisnik kreirani u Plesku.
- SSH pristup za korisnika domene.
- Composer: `/opt/plesk/php/8.x/bin/php /usr/lib/plesk-9.0/composer.phar` ili Composer iz Laravel Toolkita.

PHP binarna putanja u ovom dokumentu: `PHP=/opt/plesk/php/8.4/bin/php` (prilagodi verziji).

## Postavke hostinga
- **Document root:** `httpdocs/public`.
- PHP postavke: `memory_limit 256M`, `max_execution_time 60`, `upload_max_filesize` nebitno (nema uploada).
- Uključi "Permanent SEO-safe 301 redirect from HTTP to HTTPS".

## Prvi deploy
```bash
cd /var/www/vhosts/DOMENA/httpdocs
git clone git@git.example:booking.git .
$PHP composer.phar install --no-dev --optimize-autoloader
cp .env.example .env
$PHP artisan key:generate
$PHP artisan ciphersweet:generate-key   # upiši u .env kao CIPHERSWEET_KEY
$PHP artisan migrate --force   # upisuje i zadane predloške mailova i postavke
$PHP artisan holidays:sync $(date +%Y)
$PHP artisan holidays:sync $(( $(date +%Y) + 1 ))
$PHP artisan make:filament-user
$PHP artisan storage:link
$PHP artisan optimize
$PHP artisan filament:optimize
$PHP artisan app:check-production   # mora završiti bez GREŠKA redaka
```
**Odmah** spremi `APP_KEY` i `CIPHERSWEET_KEY` u password manager (`04-backup-i-kljucevi.md`).

Frontend assete (`npm run build`) gradi u CI-ju ili lokalno i commitaj `public/build`, osim ako je na serveru dostupan Node (Plesk Node.js ekstenzija).

## .env (bitno)
```
APP_ENV=production
APP_DEBUG=false
APP_URL=https://DOMENA
APP_TIMEZONE=UTC
APP_LOCALE=hr
LOG_CHANNEL=daily
LOG_LEVEL=warning
DB_*=…
QUEUE_CONNECTION=database
CACHE_STORE=database
SESSION_DRIVER=database
SESSION_SECURE_COOKIE=true
MAIL_MAILER=smtp
MAIL_HOST=… MAIL_PORT=587 MAIL_USERNAME=… MAIL_PASSWORD=… MAIL_ENCRYPTION=tls
MAIL_FROM_ADDRESS=noreply@DOMENA
MAIL_FROM_NAME="Farmakoterapijsko savjetovalište"
CIPHERSWEET_KEY=…
TURNSTILE_SITE_KEY=… TURNSTILE_SECRET_KEY=…
BACKUP_ARCHIVE_PASSWORD=…
BACKUP_DISKS=backup_remote,local
BACKUP_NOTIFICATION_EMAIL=…
```
`APP_TIMEZONE=UTC` je namjerno — prikaz i logika rasporeda koriste `Europe/Zagreb` eksplicitno.

## Svaki sljedeći deploy
Kao deploy skripta u Plesk Git / Laravel Toolkitu, ili ručno:
```bash
cd /var/www/vhosts/DOMENA/httpdocs
$PHP artisan down --retry=30
git pull --ff-only
$PHP composer.phar install --no-dev --optimize-autoloader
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
# migrate:rollback samo ako je nova migracija reverzibilna i nije izgubila podatke
$PHP artisan optimize && $PHP artisan queue:restart && $PHP artisan up
```
Svaki produkcijski deploy taggiraj (`v1.2.0`).

## Prava na datotekama
Vlasnik je korisnik domene (Plesk). `storage/` i `bootstrap/cache/` moraju biti zapisivi. Nakon ručnih naredbi kao root: `chown -R KORISNIK:psacln storage bootstrap/cache`.

## Završna provjera
`$PHP artisan app:check-production` provjerava: `APP_ENV`, `APP_DEBUG`, HTTPS u `APP_URL`, `SESSION_SECURE_COOKIE`, razinu logiranja, dev pakete (Debugbar), keširanu konfiguraciju, `APP_KEY` i `CIPHERSWEET_KEY`, da se mail stvarno šalje i s prave adrese, prave (ne testne) Turnstile ključeve, lozinku i udaljeni disk backupa, adresu za upozorenja backupa, da queue nije zaglavljen, aktivnog korisnika i blagdane za tekuću godinu. Ispisuje samo je li nešto postavljeno, nikad vrijednosti. Izlazni kod 1 ako postoji ijedna GREŠKA.
