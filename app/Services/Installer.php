<?php

namespace App\Services;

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

    /** @param array<string, string> $settings */
    public static function write(array $settings): void
    {
        $file = static::file();

        if (file_exists($file)) {
            // Never replace the key: connection secrets stored with it could not be read again.
            throw new RuntimeException('This site is already set up.');
        }

        touch($file);
        chmod($file, 0600);

        if (file_put_contents($file, "<?php\n\nreturn ".var_export($settings, true).";\n") === false) {
            throw new RuntimeException("Could not write $file.");
        }
    }

    /**
     * What the server needs, and whether it has it.
     *
     * @return array<string, bool>
     */
    public static function serverChecks(): array
    {
        $checks = ['PHP 8.3 or newer (this is '.PHP_VERSION.')' => version_compare(PHP_VERSION, '8.3', '>=')];

        foreach (['intl', 'zip', 'mbstring', 'openssl', 'dom', 'fileinfo', 'curl', 'gd', 'exif'] as $extension) {
            $checks["PHP extension: $extension"] = extension_loaded($extension);
        }

        $checks['PHP extension for a database: pdo_sqlite or pdo_mysql'] = extension_loaded('pdo_sqlite') || extension_loaded('pdo_mysql');

        foreach (['', 'storage', 'bootstrap/cache', 'database'] as $folder) {
            $checks['Folder is writable: '.($folder ?: 'the site folder')] = is_writable(base_path($folder));
        }

        // Made on the first upload, so until then it is its parent that must allow it.
        $uploads = is_dir(public_path('uploads')) ? public_path('uploads') : public_path();
        $checks['Folder is writable: uploads'] = is_writable($uploads);

        return $checks;
    }
}
