<?php

namespace App\Services;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/**
 * Where uploaded exports wait while they are brought over. They hold people's details, so the
 * folder is out of reach of the web and is removed as soon as the import ends.
 */
class ImportFolder
{
    /** More than any export seen, and short of filling a small host's disk. */
    private const MOST = 2147483648;

    public static function make(): string
    {
        File::ensureDirectoryExists(storage_path('app/imports'), 0700);

        // Anything left by an import the host cut off.
        foreach (File::directories(storage_path('app/imports')) as $old) {
            if (File::lastModified($old) < now()->subDay()->getTimestamp()) {
                File::deleteDirectory($old);
            }
        }

        File::ensureDirectoryExists($folder = storage_path('app/imports/'.Str::random(32)), 0700);

        return $folder;
    }

    /** Every file of the zip, by its own name alone: nothing in it can land anywhere else. */
    public static function unzip(string $zip, string $folder): void
    {
        $archive = new ZipArchive;

        if ($archive->open($zip) !== true) {
            throw new RuntimeException(__('That export file could not be opened.'));
        }

        $size = 0;

        for ($i = 0; $i < $archive->numFiles; $i++) {
            $name = str_replace('\\', '/', (string) $archive->getNameIndex($i));
            $base = basename($name);

            if ($base === '' || str_ends_with($name, '/') || str_starts_with($base, '.') || str_starts_with($name, '__MACOSX/')) {
                continue;
            }

            if (($size += $archive->statIndex($i)['size']) > self::MOST) {
                $archive->close();

                throw new RuntimeException(__('That export is too large.'));
            }

            $from = $archive->getStream($archive->getNameIndex($i));
            $to = fopen("$folder/$base", 'w');
            stream_copy_to_stream($from, $to);
            fclose($from);
            fclose($to);
        }

        $archive->close();
    }
}
