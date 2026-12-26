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

            static::removeDroppedFiles();
            static::backUpSqlite();
            Artisan::call('migrate', ['--force' => true]);
            Artisan::call('view:clear');
            file_put_contents($marker, $version);
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /**
     * Unzipping over a site never takes anything away, so delete what the last package shipped
     * and this one does not. Files the site added itself were never listed, so they stay.
     */
    private static function removeDroppedFiles(): void
    {
        if (! is_file($list = base_path('files.txt'))) {
            return;
        }

        $previous = config('cms.files_file');
        $current = array_filter(array_map('trim', file($list)));

        if (is_file($previous)) {
            foreach (array_diff(array_filter(array_map('trim', file($previous))), $current) as $path) {
                if (! str_contains($path, '..') && ! str_starts_with($path, '/') && ! preg_match(SelfUpdate::SITE_OWNED, $path)) {
                    File::delete(base_path($path));
                }
            }
        }

        file_put_contents($previous, implode("\n", $current));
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
