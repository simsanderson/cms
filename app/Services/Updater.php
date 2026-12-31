<?php

namespace App\Services;

use Closure;
use Throwable;
use Illuminate\Support\Facades\DB;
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

        if (@file_get_contents($marker) === $version && ! is_file(SelfUpdate::partial())) {
            return;
        }

        static::locked(function () use ($marker) {
            // Copying that was cut off part way is put back before anything runs on it.
            if (is_file(SelfUpdate::partial())) {
                SelfUpdate::undo();
            }

            $version = static::version();

            if (@file_get_contents($marker) === $version) {
                return;
            }

            $copy = static::backUpSqlite($version);

            try {
                Artisan::call('migrate', ['--force' => true]);
            } catch (Throwable $e) {
                // Half a change is worse than none; it is tried again on the next visit.
                if ($copy) {
                    DB::purge();
                    File::copy($copy, config('database.connections.sqlite.database'));
                }

                SelfUpdate::undo();

                throw $e;
            }

            Artisan::call('view:clear');
            static::removeDroppedFiles();
            SelfUpdate::keep();
            file_put_contents($marker, $version);
        });
    }

    /** One at a time: an update being copied in, or its database changes. Others wait. */
    public static function locked(Closure $work): void
    {
        $lock = fopen(config('cms.version_file').'.lock', 'c');
        flock($lock, LOCK_EX);

        try {
            $work();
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
    private static function backUpSqlite(string $version): ?string
    {
        $database = config('database.connections.sqlite.database');

        if (config('database.default') !== 'sqlite' || ! is_file($database)) {
            return null;
        }

        $migrator = app('migrator');
        $pending = array_diff(
            array_keys($migrator->getMigrationFiles(database_path('migrations'))),
            $migrator->repositoryExists() ? $migrator->getRepository()->getRan() : [],
        );

        if ($pending) {
            File::ensureDirectoryExists($folder = storage_path('app/backups'));
            // One for each version, so a change that keeps failing does not fill the disk.
            File::copy($database, $copy = $folder.'/before-update-'.substr($version, 0, 16).'.sqlite');

            return $copy;
        }

        return null;
    }
}
