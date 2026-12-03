<?php

namespace App\Console\Commands;

use App\Enums\ExceptionSource;
use App\Models\ScheduleException;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Final check of production settings (docs/odrzavanje/01-deploy-plesk.md).
 * Reports only whether a value is set or right, never the value itself
 * (keys, passwords, addresses). Exit code 1 when anything critical fails.
 */
#[Signature('app:check-production')]
#[Description('Provjerava produkcijske postavke (debug, HTTPS, ključevi, mail, Turnstile, backup, queue)')]
class CheckProduction extends Command
{
    private const OK = 'ok';

    private const WARN = 'upozorenje';

    private const FAIL = 'GREŠKA';

    /** Cloudflare's public test keys always pass, i.e. no protection. */
    private const TURNSTILE_TEST_KEYS = [
        '1x00000000000000000000AA', '2x00000000000000000000AB', '3x00000000000000000000FF',
        '1x0000000000000000000000000000000AA', '2x0000000000000000000000000000000AA',
        '3x0000000000000000000000000000000AA',
    ];

    /** @var list<array{0: string, 1: string, 2: string}> */
    private array $rows = [];

    public function handle(): int
    {
        $this->app();
        $this->keys();
        $this->mail();
        $this->turnstile();
        $this->backup();
        $this->queue();
        $this->data();

        $this->table(['Provjera', 'Stanje', 'Napomena'], $this->rows);

        $failed = collect($this->rows)->where(1, self::FAIL)->count();
        $warned = collect($this->rows)->where(1, self::WARN)->count();

        if ($failed > 0) {
            $this->error("Grešaka: {$failed}, upozorenja: {$warned}. Nije spremno za produkciju.");

            return self::FAILURE;
        }

        $this->info("Sve ključno je u redu. Upozorenja: {$warned}.");

        return self::SUCCESS;
    }

    private function app(): void
    {
        $this->check('APP_ENV = production', app()->environment('production'), 'Postavi APP_ENV=production.');
        $this->check('APP_DEBUG isključen', ! config('app.debug'), 'APP_DEBUG=true prikazuje greške i podatke posjetiteljima.');
        $this->check('APP_URL na HTTPS', Str::startsWith((string) config('app.url'), 'https://'), 'APP_URL mora počinjati s https:// (linkovi u mailovima).');
        $this->check('Sigurni kolačić sesije', config('session.secure') === true, 'Postavi SESSION_SECURE_COOKIE=true.');
        $this->check(
            'Razina logiranja',
            collect($this->logLevels((string) config('logging.default')))
                ->every(fn ($level) => ! in_array($level, ['debug', 'info'], true)),
            'LOG_LEVEL=warning (debug razina puni disk).',
            self::WARN,
        );
        $this->check(
            'Debugbar nije instaliran',
            ! class_exists('Fruitcake\LaravelDebugbar\ServiceProvider')
                && ! class_exists('Barryvdh\Debugbar\ServiceProvider'),
            'Instaliraj bez dev paketa: composer install --no-dev (uz APP_DEBUG=false je ionako isključen).',
            self::WARN,
        );
        $this->check('Konfiguracija keširana', app()->configurationIsCached(), 'Pokreni php artisan optimize.', self::WARN);
    }

    private function keys(): void
    {
        $this->check('APP_KEY postavljen', filled(config('app.key')), 'php artisan key:generate i spremi ključ u password manager.');
        $this->check(
            'CIPHERSWEET_KEY postavljen',
            config('ciphersweet.provider') !== 'string' || filled(config('ciphersweet.providers.string.key')),
            'php artisan ciphersweet:generate-key i spremi ključ u password manager.',
        );
    }

    private function mail(): void
    {
        $this->check(
            'Mail se stvarno šalje',
            ! in_array(config('mail.default'), ['log', 'array'], true),
            'MAIL_MAILER=smtp (log/array ne šalju mailove, a log ih sprema s podacima pacijenata).',
        );
        $this->check(
            'Adresa pošiljatelja',
            ! $this->isPlaceholderEmail((string) config('mail.from.address')),
            'MAIL_FROM_ADDRESS mora biti adresa na domeni ustanove.',
        );
    }

    private function turnstile(): void
    {
        $site = (string) config('services.turnstile.key');
        $secret = (string) config('services.turnstile.secret');

        $this->check(
            'Turnstile ključevi',
            filled($site) && filled($secret)
                && ! in_array($site, self::TURNSTILE_TEST_KEYS, true)
                && ! in_array($secret, self::TURNSTILE_TEST_KEYS, true),
            'Upiši prave TURNSTILE_SITE_KEY i TURNSTILE_SECRET_KEY (testni ključevi ne štite formu).',
        );
    }

    private function backup(): void
    {
        $disks = (array) config('backup.backup.destination.disks');

        $this->check('Lozinka arhive backupa', filled(config('backup.backup.password')), 'Postavi BACKUP_ARCHIVE_PASSWORD (i spremi je u password manager).');
        $this->check(
            'Backup na udaljenom disku',
            collect($disks)->contains(fn ($disk) => $disk !== 'local'),
            'BACKUP_DISKS mora sadržavati udaljeni disk (vidi odrzavanje/04-backup-i-kljucevi.md).',
        );

        $undefined = collect($disks)->reject(fn ($disk) => is_array(config("filesystems.disks.{$disk}")));
        $this->check(
            'Diskovi backupa postoje',
            $undefined->isEmpty(),
            'Nedefinirani disk u config/filesystems.php: '.$undefined->implode(', '),
        );

        $to = (string) config('backup.notifications.mail.to');
        $this->check(
            'Adresa za upozorenja backupa',
            ! $this->isPlaceholderEmail($to) && $to !== config('mail.from.address'),
            'Postavi BACKUP_NOTIFICATION_EMAIL na adresu koju netko čita.',
            self::WARN,
        );
    }

    private function queue(): void
    {
        $connection = config('queue.default');

        $this->check('Queue nije sync', $connection !== 'sync', 'QUEUE_CONNECTION=database (sync usporava rezervaciju).', self::WARN);

        if ($connection !== 'database' || ! Schema::hasTable('jobs')) {
            return;
        }

        $oldest = DB::table('jobs')->min('created_at');
        $this->check(
            'Queue se obrađuje',
            $oldest === null || (int) $oldest > now()->subMinutes(10)->getTimestamp(),
            'Poslovi čekaju dulje od 10 minuta: radi li cron (schedule:run)?',
        );
    }

    private function data(): void
    {
        $this->check(
            'Postoji aktivni korisnik',
            User::query()->where('is_active', true)->exists(),
            'php artisan make:filament-user',
        );

        $year = CarbonImmutable::now(config('booking.timezone'))->year;
        $this->check(
            "Blagdani za {$year}.",
            ScheduleException::query()->where('source', ExceptionSource::Holiday)->whereYear('date_from', $year)->exists(),
            "php artisan holidays:sync {$year}",
            self::WARN,
        );
    }

    private function check(string $label, bool $passed, string $hint, string $severity = self::FAIL): void
    {
        $this->rows[] = [$label, $passed ? self::OK : $severity, $passed ? '' : $hint];
    }

    /**
     * Levels of a log channel; a stack channel has none of its own.
     *
     * @return list<string|null>
     */
    private function logLevels(string $channel, int $depth = 0): array
    {
        $config = config("logging.channels.{$channel}");

        if (($config['driver'] ?? null) === 'stack' && $depth < 3) {
            return collect($config['channels'] ?? [])
                ->flatMap(fn ($name) => $this->logLevels((string) $name, $depth + 1))
                ->all();
        }

        return [$config['level'] ?? 'debug'];
    }

    private function isPlaceholderEmail(string $email): bool
    {
        return blank($email)
            || (bool) preg_match('/@(example\.(com|org|net|test)|localhost)$|\.test$/i', $email);
    }
}
