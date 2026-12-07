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
Odluka 24: backupe radi **Plesk** (inkrementalno), aplikacija ih ne zakazuje.

**Plesk → Backup Manager → Schedule:**
- dnevno inkrementalni, tjedno puni backup cijele pretplate (datoteke + baza);
- spremište: udaljeno (FTP/S3/…) u EU, ne samo na istom serveru;
- zadržavanje: barem 4 tjedna punih backupa;
- obavijest mailom kad backup ne uspije;
- **isključi `.env` iz backupa** (Backup Settings → *Exclude specific files from backup*: `httpdocs/.env`). Tako ključevi nikad nisu u istom backupu kao baza. Kod restorea `.env` se slaže ponovno iz password managera.

Ostaje i ručni backup samo baze (`spatie/laravel-backup`), npr. prije migracije koja mijenja `patients` ili `appointments`:
```bash
$PHP artisan backup:run --only-db    # šifrirana zip arhiva u storage/app/private/fts-booking/
$PHP artisan backup:list
```
Arhiva je AES-256 (`BACKUP_ARCHIVE_PASSWORD`, u password manager), provjerena nakon izrade, bez tablica `sessions`, `cache`, `cache_locks`. `DB_DUMP_BINARY_PATH` samo ako `mysqldump` nije na PATH-u.

Datoteke aplikacije su u Gitu. Jedini upload je logo ustanove (`storage/app/public/branding`, ulazi u Plesk backup pretplate; lako se ponovno učita). Baza je jedini nenadomjestivi podatak, uz ključeve.

## Restore
```bash
# 1a. Plesk backup: Backup Manager → odaberi backup → Restore → samo baza (ili cijela pretplata).
#     Nakon restorea pretplate vrati .env iz password managera (nije u backupu).
# 1b. Ručni backup aplikacije: raspakiraj (lozinka = BACKUP_ARCHIVE_PASSWORD).
#     Arhiva je AES-256: obični `unzip` je ne zna otvoriti, koristi 7-Zip.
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
