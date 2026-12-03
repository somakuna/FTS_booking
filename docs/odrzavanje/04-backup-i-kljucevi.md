# Održavanje 04 — Backup i ključevi

## Ključevi (najvažnije u cijelom dokumentu)
| Ključ | Šifrira | Gubitak znači |
|---|---|---|
| `APP_KEY` | sesije, komentare, dodatna polja termina, mail log primatelje | nečitljivi komentari i odgovori |
| `CIPHERSWEET_KEY` | ime, prezime, email, telefon, datum rođenja + blind indexe | **trajni gubitak svih podataka o pacijentima** |

Pravila:
- Oba ključa u password manageru (npr. Bitwarden/Vaultwarden) **i** na papiru u sefu ili kod klijenta u zapečaćenoj kuverti.
- Ključevi **nikad** u istom backupu kao baza (backup ne sadrži `.env`).
- Backup baze bez ključeva je beskoristan napadaču — i tebi, ako ključeve izgubiš.

### Rotacija
- **APP_KEY:** novi ključ u `APP_KEY`, stari dodaj u `APP_PREVIOUS_KEYS` (Laravel tada dešifrira i starim). Šifrirana polja se postupno re-enkriptiraju pri spremanju; za potpunu rotaciju pokreni `php artisan app:reencrypt`, zatim ukloni stari ključ. Naredba sama pronalazi sve kolone s `encrypted` castom u `app/Models`, dešifrira ih (trenutni ili stari ključ) i šifrira trenutnim; ne dira activity log ni blind indexe. Ako javi grešku, stari ključ ostaje u `APP_PREVIOUS_KEYS`. Prije rotacije pričekaj da queue bude prazan (poslovi s mailovima su šifrirani) — korisnici će se morati ponovno prijaviti.
- **CIPHERSWEET_KEY:** generiraj novi (`ciphersweet:generate-key`), pokreni re-enkripciju paketa (`ciphersweet:encrypt` za model `App\Models\Patient` s novim ključem — točnu sintaksu provjeri u README paketa za instaliranu verziju), zatim zamijeni ključ u `.env`. Prije toga obavezno backup. Rotirati samo kod sumnje na kompromitaciju.

## Backup
Dva neovisna sloja:
1. **`spatie/laravel-backup`** — dnevno u 02:00 samo baza (`--only-db`), arhiva šifrirana AES-256 (`BACKUP_ARCHIVE_PASSWORD`) i provjerena nakon izrade, na udaljeni S3-kompatibilni disk u EU (drugi server ili storage provider) + lokalno. Zakazano samo kad je `APP_ENV=production`.
   Zadržavanje: svi backupi 7 dana, zatim jedan tjedno 4 tjedna i jedan mjesečno 6 mjeseci; najviše 5000 MB.
   Mail ide samo kad nešto ne valja: neuspjeli backup/čišćenje ili `backup:monitor` (08:00) nađe backup stariji od 1 dana ili prevelik.
   Dump ne sadrži tablice `sessions`, `cache`, `cache_locks` (ne trebaju za restore, a sesije sadrže IP adrese).

   `.env`:
   ```
   BACKUP_ARCHIVE_PASSWORD=…          # u password manager, nikad u backup
   BACKUP_DISKS=backup_remote,local   # udaljeni disk prvi; ako jedan ne radi, ostali se ipak pišu
   BACKUP_NOTIFICATION_EMAIL=…        # adresa koju netko čita
   DB_DUMP_BINARY_PATH=               # samo ako mysqldump nije na PATH-u
   ```
   Disk `backup_remote` dodaje se u `config/filesystems.php` kad bude poznat provider (S3-kompatibilan: endpoint, bucket, ključevi u `.env`). Ručno: `$PHP artisan backup:run --only-db`, popis: `$PHP artisan backup:list`.
2. **Plesk backup** — tjedno, cijela pretplata (datoteke + baza), na udaljeni FTP/S3 repozitorij.

Datoteke aplikacije su u Gitu; nema uploada, pa je baza jedini nenadomjestivi podatak (uz ključeve).

## Restore
```bash
# 1. Preuzmi arhivu s udaljenog diska, raspakiraj (lozinka = BACKUP_ARCHIVE_PASSWORD).
#    Arhiva je AES-256: obični `unzip` je ne zna otvoriti, koristi 7-Zip.
7z x -p"$BACKUP_ARCHIVE_PASSWORD" 2026-12-01-02-00-00.zip
# 2. Stavi aplikaciju u maintenance
$PHP artisan down
# 3. Uvezi dump (u praznu bazu ili preko postojeće)
mysql -u USER -p BAZA < db-dumps/mysql-BAZA.sql
# 4. Provjeri da .env ima ISTE APP_KEY i CIPHERSWEET_KEY kao u trenutku backupa
$PHP artisan optimize && $PHP artisan queue:restart && $PHP artisan up
# 5. Provjera: otvori pacijenta u adminu (ime se mora vidjeti), pretraži po imenu
```
Greška `The MAC is invalid` ili nečitljiva imena znače pogrešan ključ — vrati ključeve iz password managera.

## Test restorea (kvartalno)
Restore zadnjeg backupa u zasebnu bazu na stagingu ili lokalno, provjeri broj termina i jednog pacijenta, zapiši datum testa u `06-periodicni-zadaci.md` dnevnik.
