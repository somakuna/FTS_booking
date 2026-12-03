# 02 — Stack

## Platforma
- Plesk VPS (Contabo), PHP 8.3+ preko Plesk PHP handlera (FPM).
- MariaDB 10.11+ / MySQL 8, `utf8mb4_unicode_ci`.
- Laravel (zadnja stabilna major verzija u trenutku početka).
- Filament (zadnja stabilna major verzija; provjeriti kompatibilnost svih Filament pluginova prije odabira).
- Livewire + Tailwind za javni booking.
- Queue driver: `database`. Cache/session: `database` ili `file` (Redis nije potreban).
- Mail: SMTP transakcijskog servisa s EU podatkovnim centrom.

**Odabrane verzije (početak, 2026-12):** Laravel 13, Filament 5 (Livewire 4), Pest 5, PHPUnit 13, PHP 8.4 (lokalno `D:\xampp\php84`).
Kalendar: `guava/calendar` ^3 (wrapper za vkurko/calendar, MIT; podržava Filament 5 / Laravel 13).
Ostalo: laravel-ciphersweet 1.10, laravel-tags 4, laravel-activitylog 5, laravel-settings 3, laravel-backup 10, yasumi 2, laravel-cloudflare-turnstile 3 (`config/services.php` → `turnstile`).
Admin tema: primarna boja `Color::Emerald` (smaragdna zelena; zahtjev korisnika 03.12.2026., prije cyan), svijetla/tamna/sustav prekidač u korisničkom izborniku. Javni booking koristi istu paletu.
Testovi koriste fiksni ključ samo za testove (`phpunit.xml`; `random` provider ne radi s `EncryptedRow`, jer svaki poziv daje novi ključ) i brzi hash blind indexa (`BLIND_INDEX_FAST=true`). Lokalni i produkcijski ključ su u `.env`.
Hrvatski prijevodi koji nedostaju u Filamentu su u `lang/vendor/<namespace>/hr` (spajaju se s Filamentovima); `FilamentTranslationsTest` pada ako nakon nadogradnje Filamenta neki string nema prijevod.
Admin ima vlastitu Filament temu `resources/css/filament/admin/theme.css` (uključuje CSS kalendara), gradi se s `npm run build`; testovi rade bez builda (`withoutVite()`).
Izvan produkcije uključen je `Model::preventLazyLoading()` — relacije koje se prikazuju u popisima moraju se eager loadati.
Datumi iz DatePickera su `Y-m-d`; datum + vrijeme iz forme spaja `App\Support\LocalDateTime::combine()` (Europe/Zagreb).
`app.timezone` je uvijek `UTC`; zona rasporeda je u `config('booking.timezone')`. Zadana klasa datuma je `CarbonImmutable` (`AppServiceProvider`).

## Paketi
| Paket | Namjena |
|---|---|
| `filament/filament` | admin panel, forme, tablice, MFA (opcionalno) |
| Filament wrapper za `vkurko/calendar` (Event Calendar, MIT) | kalendar, uključujući prikaz po resursima. FullCalendar resource prikazi su komercijalni — ne koristiti. |
| `spatie/laravel-ciphersweet` | šifriranje PII + blind indexi |
| `spatie/laravel-tags` | tagovi |
| `spatie/laravel-activitylog` | audit log |
| `spatie/laravel-settings` | globalne postavke (pravila, prekidač, podaci ustanove) |
| `spatie/laravel-backup` | backup baze na udaljenu lokaciju |
| `azuyalabs/yasumi` | hrvatski blagdani (uključujući pomične) |
| `ryangjchandler/laravel-cloudflare-turnstile` ili vlastiti validator | Turnstile na booking formi |
| `pestphp/pest` | testovi |
| `laravel/pint` | code style |
| `barryvdh/laravel-debugbar` (samo `--dev`) | lokalni debug: upiti, Livewire, vrijeme (odluka 23) |

Ne dodavati nove pakete bez upisa u `docs/13-odluke.md`.

## Struktura koda
```
app/
  Actions/Appointments/      CreateAppointment, MoveAppointment, CancelAppointment
  Actions/Patients/          MergePatients, AnonymizePatient
  Actions/Schedules/         SyncHolidays
  Enums/                     AppointmentStatus, AppointmentSource, ExceptionType, MailEvent, MailRecipient, FieldType
  Models/
  Services/
    Availability/            AvailabilityService, IntervalSet, BookingPolicy, OnlineBookingGate
    Patients/                PatientSearch, NameNormalizer, PhoneNormalizer, DuplicateFinder
    Mail/                    TemplateRenderer, TemplateResolver, AppointmentMailer
    CipherSweet/             NormalizeName, Prefix3 (transformacije)
  Settings/                  BookingSettings, ClinicSettings
  Filament/                  Resources, Pages, Widgets
  Livewire/Booking/          BookingWizard
  Http/Controllers/          AppointmentLinkController (/potvrda, /termin), AgendaPrintController
  Console/Commands/          ExpirePending, SendReminders, DailyAgenda, HolidaysSync, PurgeExpiredPatients, Diagnose
```

## Konvencije
- Servisi su bez stanja; ovisnosti kroz konstruktor.
- Novac i plaćanja ne postoje — ne uvoditi.
- Enumi su PHP backed enumi (`string`), spremaju se kao `VARCHAR`, ne MySQL `ENUM`.
