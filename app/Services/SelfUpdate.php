<?php

namespace App\Services;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use ZipArchive;

/** Updates the site from the project's "latest" release on GitHub. */
class SelfUpdate
{
    /** Paths an update must never write, whatever the zip says. */
    public const SITE_OWNED = '~^(site\.php$|\.env|(public/)?\.htaccess$|public/(robots\.txt|favicon\.ico)$|database/.*\.sqlite|storage/|public/uploads/)~';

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

            static::unpack($zip, base_path());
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

        if (! $archive->extractTo($into, $names)) {
            throw new RuntimeException(__('Some files could not be written. Unzip cms-update.zip over the site to finish.'));
        }

        $archive->close();
    }
}
