# Održavanje 02 — Cron i queue

## Jedini cron u Plesku
Plesk → Domena → **Scheduled Tasks** → Add task:
- Tip: *Run a command*, svake minute (`* * * * *`)
- Naredba:
```bash
cd /var/www/vhosts/DOMENA/httpdocs && /opt/plesk/php/8.4/bin/php artisan schedule:run >> /dev/null 2>&1
```
Uključi slanje obavijesti o greškama na svoj email.

Backup nije u scheduleru: radi ga Plesk (odluka 24, `04-backup-i-kljucevi.md`).

## Što scheduler pokreće (`routes/console.php`)
| Naredba | Kad | Svrha |
|---|---|---|
| `queue:work --stop-when-empty --max-time=50 --tries=3` | svake minute, `withoutOverlapping()` | mailovi |
| `booking:expire-pending` | svakih 5 min | oslobađa neverificirane rezervacije |
| `booking:send-reminders` | svakih 5 min | podsjetnici |
| `booking:daily-agenda` | svakih 5 min; šalje jednom dnevno nakon `daily_agenda_time` (Europe/Zagreb) | jutarnja agenda osoblju (propušteno se nadoknadi isti dan) |
| `holidays:sync --next-year` | 1. studenog | blagdani za sljedeću godinu |
| `patients:purge-expired` | 1. u mjesecu, 03:30 | GDPR anonimizacija |
| `model:prune --model=ScheduleException` | 1. u mjesecu, 03:45 | brisanje blagdana/iznimki starijih od 2 godine (`04-dostupnost.md`) |
| `activitylog:clean` | nedjeljom 04:00 | audit stariji od 730 dana |
| `queue:prune-failed --hours=720` | nedjeljom 04:10 | čišćenje neuspjelih jobova |

## Provjera
```bash
$PHP artisan schedule:list           # što je zakazano i kad (vremena su u UTC-u)
$PHP artisan queue:monitor database:default --max=50
$PHP artisan queue:failed            # neuspjeli jobovi
$PHP artisan queue:retry all         # ponovi neuspjele
```
Ako mailovi kasne više od 2 minute, cron ne radi ili je queue zaglavljen (`05-problemi.md`).

## Zašto bez supervisora
Volumen je mali (desetci mailova dnevno). `--stop-when-empty` svake minute znači najviše ~1 min kašnjenja, bez dodatnog servisa na serveru. Ako volumen bitno naraste, prijeđi na supervisor (`queue:work` kao daemon) i upiši to u `docs/13-odluke.md`.
