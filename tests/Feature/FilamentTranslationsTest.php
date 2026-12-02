<?php

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Lang;

/**
 * Every English Filament string must have a Croatian translation, either in
 * Filament's own hr files or in our overrides in lang/vendor/{namespace}/hr.
 */
it('has a Croatian translation for every Filament string', function () {
    $namespaces = [
        'actions' => 'filament-actions',
        'filament' => 'filament-panels',
        'forms' => 'filament-forms',
        'infolists' => 'filament-infolists',
        'notifications' => 'filament-notifications',
        'query-builder' => 'filament-query-builder',
        'schemas' => 'filament-schemas',
        'support' => 'filament',
        'tables' => 'filament-tables',
        'widgets' => 'filament-widgets',
    ];

    $missing = [];

    foreach ($namespaces as $package => $namespace) {
        $enDir = base_path("vendor/filament/{$package}/resources/lang/en");
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($enDir, FilesystemIterator::SKIP_DOTS));

        foreach ($files as $file) {
            $group = str_replace('\\', '/', substr($file->getPathname(), strlen($enDir) + 1, -4));

            foreach (array_keys(Arr::dot(require $file->getPathname())) as $key) {
                $fullKey = "{$namespace}::{$group}.{$key}";

                if (! Lang::has($fullKey, 'hr', false)) {
                    $missing[] = $fullKey;
                }
            }
        }
    }

    expect($missing)->toBe([]);
});
