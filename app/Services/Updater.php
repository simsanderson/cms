<?php

namespace App\Services;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;

/**
 * Finishes an update done by copying new files over a site, for hosts with no command line:
 * applies database changes and drops compiled pages left from the old version.
 */
class Updater
{
    /** Changes when a new package is unpacked or a migration is added. */
    public static function version(): string
    {
        $release = is_file($file = base_path('version.txt')) ? trim(file_get_contents($file)) : '';

        return sha1($release.implode('|', array_map('basename', glob(database_path('migrations/*.php')))));
    }

    public static function applyIfNeeded(): void
    {
        $marker = config('cms.version_file');
        $version = static::version();

        if (@file_get_contents($marker) === $version) {
            return;
        }

        // One request does the work; any others wait here and then find it done.
        $lock = fopen($marker.'.lock', 'c');
        flock($lock, LOCK_EX);

        try {
            if (@file_get_contents($marker) === $version) {
                return;
            }

            static::backUpSqlite();
            Artisan::call('migrate', ['--force' => true]);
            Artisan::call('view:clear');
            file_put_contents($marker, $version);
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /** Keeps a copy of a SQLite database before changing it. MySQL is backed up by the host. */
    private static function backUpSqlite(): void
    {
        $database = config('database.connections.sqlite.database');

        if (config('database.default') !== 'sqlite' || ! is_file($database)) {
            return;
        }

        $migrator = app('migrator');
        $pending = array_diff(
            array_keys($migrator->getMigrationFiles(database_path('migrations'))),
            $migrator->repositoryExists() ? $migrator->getRepository()->getRan() : [],
        );

        if ($pending) {
            File::ensureDirectoryExists($folder = storage_path('app/backups'));
            File::copy($database, $folder.'/before-update-'.now()->format('Ymd-His').'.sqlite');
        }
    }
}
