<?php

namespace App\Services;

use Throwable;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use ZipArchive;

/** Updates the site from the project's "latest" release on GitHub. */
class SelfUpdate
{
    /** Paths an update must never write, whatever the zip says. */
    public const SITE_OWNED = '~^(site\.php$|\.env|(public/)?\.htaccess$|public/(robots\.txt|favicon\.ico)$|database/.*\.sqlite|storage/|public/uploads/|custom/)~';

    public static function installed(): ?string
    {
        return is_file($file = base_path('version.txt')) ? trim(file_get_contents($file)) : null;
    }

    /** @return array{version: string, url: string, sha256: ?string} */
    public static function latest(): array
    {
        $repository = config('cms.repository');
        $release = Http::timeout(20)->get("https://api.github.com/repos/$repository/releases/tags/latest")->throw()->json();
        $assets = collect($release['assets'] ?? [])->keyBy('name');

        if (! $assets->has('cms-update.zip') || ! $assets->has('version.txt')) {
            throw new RuntimeException(__('The latest release has no update in it yet.'));
        }

        return [
            'version' => trim(Http::timeout(20)->get($assets['version.txt']['browser_download_url'])->throw()->body()),
            'url' => $assets['cms-update.zip']['browser_download_url'],
            'sha256' => str($assets['cms-update.zip']['digest'] ?? '')->after('sha256:')->toString() ?: null,
        ];
    }

    public static function install(): string
    {
        $latest = static::latest();

        if (! is_writable(base_path()) || ! is_writable(base_path('app'))) {
            throw new RuntimeException(__('The web server cannot write to the site folder. Unzip cms-update.zip over it instead.'));
        }

        set_time_limit(300);
        File::ensureDirectoryExists($folder = storage_path('app/updates'));
        $zip = "$folder/cms-update.zip";

        try {
            Http::timeout(240)->sink($zip)->get($latest['url'])->throw();

            if ($latest['sha256'] && ! hash_equals($latest['sha256'], hash_file('sha256', $zip))) {
                throw new RuntimeException(__('The download does not match what GitHub published. Nothing was changed.'));
            }

            Updater::locked(fn () => static::unpack($zip, base_path()));
        } finally {
            File::delete($zip);
        }

        return $latest['version'];
    }

    public static function unpack(string $zip, string $into): void
    {
        $archive = new ZipArchive;

        if ($archive->open($zip) !== true) {
            throw new RuntimeException(__('The download is not a zip file. Nothing was changed.'));
        }

        $names = [];

        for ($i = 0; $i < $archive->numFiles; $i++) {
            $name = $archive->getNameIndex($i);

            if (str_contains($name, '..') || str_starts_with($name, '/')) {
                throw new RuntimeException(__('The download has an unsafe path in it. Nothing was changed.'));
            }

            if (! preg_match(self::SITE_OWNED, $name)) {
                $names[] = $name;
            }
        }

        if (! in_array('artisan', $names, true)) {
            throw new RuntimeException(__('The download is not this program. Nothing was changed.'));
        }

        static::replace($archive, $names, $into);
        $archive->close();
    }

    /**
     * Puts the new files in, or none of them: every file about to be written over is kept aside
     * first and put back if anything goes wrong.
     *
     * @param  list<string>  $names
     */
    private static function replace(ZipArchive $archive, array $names, string $into): void
    {
        $files = array_values(array_filter($names, fn (string $name) => ! str_ends_with($name, '/')));

        foreach ($files as $name) {
            $target = "$into/$name";

            if (is_dir($target) || (is_file($target) && ! is_writable($target))) {
                throw new RuntimeException(__('The web server cannot write to :file. Nothing was changed.', ['file' => $name]));
            }
        }

        File::ensureDirectoryExists($aside = storage_path('app/updates/previous'));
        File::cleanDirectory($aside);
        $new = [];

        foreach ($files as $name) {
            if (! is_file("$into/$name")) {
                $new[] = $name;

                continue;
            }

            File::ensureDirectoryExists(dirname("$aside/$name"));

            if (! File::copy("$into/$name", "$aside/$name")) {
                throw new RuntimeException(__('There is no room to keep a copy of the old files. Nothing was changed.'));
            }
        }

        // Written first: a copy cut off part way is put back on the next visit.
        File::put("$aside.new", implode("\n", $new));
        File::put(static::partial(), '');

        try {
            $done = $archive->extractTo($into, $names);
        } catch (Throwable $e) {
            report($e);
            $done = false;
        }

        if (! $done) {
            File::delete(array_map(fn (string $name) => "$into/$name", $new));
            File::copyDirectory($aside, $into);
            File::delete([static::partial(), "$aside.new"]);

            throw new RuntimeException(__('Some files could not be written, so the old ones were put back.'));
        }

        // The old files are kept until the database change has worked too.
        File::delete(static::partial());
    }

    /** There while new files are being copied in. */
    public static function partial(): string
    {
        return storage_path('app/updates/copying');
    }

    /** Puts the files from before the last update back. */
    public static function undo(): void
    {
        if (! is_file($list = storage_path('app/updates/previous.new'))) {
            return;
        }

        File::delete(array_map(fn (string $name) => base_path($name), array_filter(explode("\n", File::get($list)))));
        File::copyDirectory(storage_path('app/updates/previous'), base_path());
        self::keep();
    }

    /** The update is in; the old files are no longer needed. */
    public static function keep(): void
    {
        File::delete([storage_path('app/updates/previous.new'), static::partial()]);
        File::deleteDirectory(storage_path('app/updates/previous'));
    }
}
