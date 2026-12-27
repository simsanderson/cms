<?php

namespace App\Services;

use Throwable;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Writes site.php, the one file holding what the app needs before it can read its database. */
class Installer
{
    public static function file(): string
    {
        return config('cms.site_file');
    }

    public static function newKey(): string
    {
        return 'base64:'.base64_encode(random_bytes(32));
    }

    /** A new SQLite site gets a name nobody can guess, should a host ever serve the folder. */
    public static function databaseFile(): string
    {
        touch($file = database_path($name = 'site-'.bin2hex(random_bytes(12)).'.sqlite'));
        chmod($file, 0600);

        // Kept as a name alone, so the site can be moved.
        return $name;
    }

    /** Whether files that must stay private can be fetched from that address. */
    public static function folderIsOnShow(string $url): bool
    {
        $name = 'canary-'.bin2hex(random_bytes(8)).'.txt';
        $file = storage_path("app/$name");
        file_put_contents($file, $secret = bin2hex(random_bytes(16)));

        try {
            return str_contains(Http::timeout(5)->withoutRedirecting()->get(rtrim($url, '/')."/storage/app/$name")->body(), $secret);
        } catch (Throwable) {
            return false;
        } finally {
            @unlink($file);
        }
    }

    /**
     * The wizard asks for this, so only someone who can read the site's files can finish it.
     */
    public static function setupCode(): string
    {
        if (! is_file($file = static::setupCodeFile())) {
            // A PHP file is run, never shown, even by a host that serves the whole folder.
            file_put_contents($file, "<?php\n// Setup code: ".bin2hex(random_bytes(5))."\n", LOCK_EX);
            chmod($file, 0644);
        }

        preg_match('/Setup code: (\w+)/', (string) file_get_contents($file), $found);

        return $found[1] ?? '';
    }

    public static function setupCodeFile(): string
    {
        return config('cms.setup_code_file');
    }

    /** @param array<string, string> $settings */
    public static function write(array $settings): void
    {
        $file = static::file();

        if (file_exists($file)) {
            // Never replace the key: connection secrets stored with it could not be read again.
            throw new RuntimeException(__('This site is already set up.'));
        }

        touch($file);
        chmod($file, 0600);

        if (file_put_contents($file, "<?php\n\nreturn ".var_export($settings, true).";\n") === false) {
            throw new RuntimeException(__('Could not write :file.', ['file' => $file]));
        }
    }

    /**
     * What the server needs, and whether it has it.
     *
     * @return array<string, bool>
     */
    public static function serverChecks(): array
    {
        $checks = [__('PHP 8.3 or newer (this is :version)', ['version' => PHP_VERSION]) => version_compare(PHP_VERSION, '8.3', '>=')];

        foreach (['intl', 'zip', 'mbstring', 'openssl', 'dom', 'fileinfo', 'curl', 'gd', 'exif'] as $extension) {
            $checks[__('PHP extension: :name', ['name' => $extension])] = extension_loaded($extension);
        }

        $checks[__('PHP extension for a database: pdo_sqlite or pdo_mysql')] = extension_loaded('pdo_sqlite') || extension_loaded('pdo_mysql');

        foreach (['', 'storage', 'bootstrap/cache', 'database'] as $folder) {
            $checks[__('Folder is writable: :folder', ['folder' => $folder ?: __('the site folder')])] = is_writable(base_path($folder));
        }

        // Made on the first upload, so until then it is its parent that must allow it.
        $uploads = is_dir(public_path('uploads')) ? public_path('uploads') : public_path();
        $checks[__('Folder is writable: :folder', ['folder' => 'uploads'])] = is_writable($uploads);

        return $checks;
    }
}
