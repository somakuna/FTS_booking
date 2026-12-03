<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use ReflectionClass;

/**
 * APP_KEY rotation (docs/odrzavanje/04-backup-i-kljucevi.md): every column
 * with an `encrypted…` cast is decrypted (current or APP_PREVIOUS_KEYS) and
 * encrypted again with the current APP_KEY. Works on raw values, so no model
 * events, activity log entries or CipherSweet re-hashing happen. Models are
 * discovered from app/Models, so a new encrypted cast is covered
 * automatically. Values are never printed.
 */
#[Signature('app:reencrypt')]
#[Description('Ponovno šifrira sva polja s encrypted castom trenutnim APP_KEY-em')]
class ReencryptData extends Command
{
    public function handle(): int
    {
        $failed = 0;

        foreach (self::encryptedColumns() as $class => $columns) {
            /** @var Model $model */
            $model = new $class;
            $table = $model->getTable();
            $key = $model->getKeyName();
            $done = 0;

            DB::table($table)
                ->select([$key, ...$columns])
                ->orderBy($key)
                ->chunkById(200, function ($rows) use ($table, $key, $columns, &$done, &$failed) {
                    foreach ($rows as $row) {
                        $values = [];

                        foreach ($columns as $column) {
                            if ($row->{$column} === null) {
                                continue;
                            }

                            try {
                                $values[$column] = Crypt::encryptString(Crypt::decryptString($row->{$column}));
                            } catch (DecryptException) {
                                $failed++;
                                $this->warn("{$table}.{$column} #{$row->{$key}}: ne može se dešifrirati");
                            }
                        }

                        if ($values !== []) {
                            DB::table($table)->where($key, $row->{$key})->update($values);
                            $done++;
                        }
                    }
                }, $key);

            $this->line("{$table} (".implode(', ', $columns)."): {$done}");
        }

        if ($failed > 0) {
            $this->error("Nije uspjelo: {$failed}. Provjerite APP_PREVIOUS_KEYS; stari ključ ne uklanjajte.");

            return self::FAILURE;
        }

        $this->info('Gotovo. Stari ključ se sada može ukloniti iz APP_PREVIOUS_KEYS.');

        return self::SUCCESS;
    }

    /**
     * @return array<class-string<Model>, list<string>>
     */
    public static function encryptedColumns(): array
    {
        $result = [];

        foreach (glob(app_path('Models/*.php')) as $file) {
            $class = 'App\\Models\\'.basename($file, '.php');

            if (! class_exists($class) || ! is_subclass_of($class, Model::class) || (new ReflectionClass($class))->isAbstract()) {
                continue;
            }

            $columns = array_keys(array_filter(
                (new $class)->getCasts(),
                fn (string $cast) => Str::startsWith($cast, 'encrypted') || Str::contains($cast, 'AsEncrypted'),
            ));

            if ($columns !== []) {
                $result[$class] = $columns;
            }
        }

        ksort($result);

        return $result;
    }
}
